<?php
namespace Mubarik\WeightVolumeDimensionShipping\Model\Carrier;

use Magento\Quote\Model\Quote\Address\RateRequest;
use Magento\Shipping\Model\Rate\ResultFactory;
use Magento\Quote\Model\Quote\Address\RateResult\MethodFactory;
use Magento\Shipping\Model\Carrier\AbstractCarrier;
use Magento\Shipping\Model\Carrier\CarrierInterface;
use Psr\Log\LoggerInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Mubarik\WeightVolumeDimensionShipping\Logger\Logger as PFShippingLogger;
use Magento\Quote\Model\Quote\Address\RateResult\ErrorFactory;
use Magento\Checkout\Model\Session;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\ScopeInterface;

class WeightVolumeDimensionShipping extends AbstractCarrier implements CarrierInterface
{
    /**
     * @var string
     */
    protected $_code = 'WeightVolumeDimensionShipping';

    /**
     * @var array
     */
    private $memoization = [];

    protected $boxCache = [];

    /**
     * @var array
     */
    private $rateCache = [];

    /**
     * @var ResultFactory
     */
    protected $_rateResultFactory;

    /**
     * @var MethodFactory
     */
    protected $_rateMethodFactory;

    /**
     * @var Filesystem
     */
    protected $_filesystem;

    /**
     * @var LoggerInterface
     */
    protected $logger;

    /**
     * @var ScopeConfigInterface
     */
    protected $scopeConfig;

    /**
     * @var PFShippingLogger
     */
    protected $pfshippingLogger;

    /**
     * @var ProductRepositoryInterface
     */
    protected $productRepository;

    /**
     * @var Session
     */
    protected $checkoutSession;

    /**
     * @var StoreManagerInterface
     */
    protected $storeManager;

    /**
     * __construct function
     *
     * @param ScopeConfigInterface $scopeConfig
     * @param ErrorFactory $rateErrorFactory
     * @param LoggerInterface $logger
     * @param ResultFactory $rateResultFactory
     * @param MethodFactory $rateMethodFactory
     * @param Filesystem $filesystem
     * @param ProductRepositoryInterface $productRepository
     * @param PFShippingLogger $pfshippingLogger
     * @param Session $checkoutSession
     * @param StoreManagerInterface $storeManager
     * @param array $data
     */
    public function __construct(
        ScopeConfigInterface $scopeConfig,
        ErrorFactory $rateErrorFactory,
        LoggerInterface $logger,
        ResultFactory $rateResultFactory,
        MethodFactory $rateMethodFactory,
        Filesystem $filesystem,
        ProductRepositoryInterface $productRepository,
        PFShippingLogger $pfshippingLogger,
        Session $checkoutSession,
        StoreManagerInterface $storeManager,
        array $data = []
    ) {
        $this->scopeConfig = $scopeConfig;
        $this->_rateResultFactory = $rateResultFactory;
        $this->_rateMethodFactory = $rateMethodFactory;
        $this->_filesystem = $filesystem;
        $this->logger = $logger;
        $this->productRepository = $productRepository;
        $this->pfshippingLogger = $pfshippingLogger;
        $this->checkoutSession = $checkoutSession;
        $this->storeManager = $storeManager;
        parent::__construct($scopeConfig, $rateErrorFactory, $logger, $data);
    }
    /**
     * Collect shipping rates
     */
    public function collectRates(RateRequest $request)
    {
        $result = $this->_rateResultFactory->create();

        $items = $request->getAllItems();

        if (!$items) {
            return false;
        }

        // Load CSV prices
        $prices = $this->loadCsvPrices($request->getDestCountryId(), $request->getDestRegionCode(), $request->getDestPostcode());

        // Calculate optimized shipping cost
        $calc = $this->calculateOptimizedShipping($items, $prices);

        if ($calc !== false && isset($calc['cost'])) {
            $shippingCost = $calc['cost'];

            //Do not show method if cost is 0
            if ($shippingCost <= 0) {
                return $result;
            }

            $bestPacking  = $calc['packing'];
            // 🔹 Save to checkout session
            
            // 🔹 Generate formatted summary
            $showSkuDetails = $this->scopeConfig->isSetFlag(
                'carriers/WeightVolumeDimensionShipping/show_sku_in_box_summary'
            );
            
            $summary = $showSkuDetails
            ? $this->formatPackedBoxSummary($bestPacking)
            : $this->formatPackedBoxTypeSummary($bestPacking);

            $this->logger->info($summary);
            
            $this->checkoutSession->setDimbasedSelectedBox($summary);
            // $this->checkoutSession->setDimbasedBoxSummary($summary);

            $method = $this->_rateMethodFactory->create();
            $method->setCarrier($this->_code);
            $method->setCarrierTitle($this->getConfigData('title'));
            $method->setMethod($this->_code);
            $method->setMethodTitle($this->getConfigData('name'));
            $method->setPrice($shippingCost);
            $method->setCost($shippingCost);
            $result->append($method);
        }

        return $result;
    }

    /**
     * loadCsvPrices function
     *
     * @param string $country
     * @param string $state
     * @param string $zipcode
     * @return void
     */
    protected function loadCsvPrices($country, $state, $zipcode)
    {
        $cacheKey = '';
        if (!empty($country) && !empty($state) && !empty($zipcode)) {
            $cacheKey = strtoupper(trim($country)) . '_' . strtoupper(trim($state)) . '_' . trim($zipcode);
        }
        
        if (isset($this->rateCache[$cacheKey])) {
            return $this->rateCache[$cacheKey];
        }

        $storeManager = $this->storeManager;
        $websiteCode = $storeManager->getWebsite()->getCode();

        $mediaDir = $this->_filesystem->getDirectoryRead(\Magento\Framework\App\Filesystem\DirectoryList::MEDIA);
        $fileName = $this->scopeConfig->getValue(
            'carriers/WeightVolumeDimensionShipping/rate_csv_file',
            \Magento\Store\Model\ScopeInterface::SCOPE_WEBSITES,
            $websiteCode
        );

        if (empty($fileName)) return null;

        $csvFile = $mediaDir->getAbsolutePath('WeightVolumeDimensionShipping/' . $fileName);
        if (!is_file($csvFile)) return null;

        $prices = [];
        if (($handle = fopen($csvFile, "r")) !== false) {
            $header = fgetcsv($handle); // skip header
            while (($data = fgetcsv($handle)) !== false) {
                if ($data[0] == $country && $data[1] == $state && $data[2] == $zipcode) {
                    $prices['caja_chica'] = floatval($data[3]);
                    $prices['caja_grande'] = floatval($data[4]);
                    $prices['pallet_chico'] = floatval($data[5]);
                    $prices['pallet_grande'] = floatval($data[6]);
                    break;
                }
            }
            fclose($handle);
        }

        $this->rateCache[$cacheKey] = $prices;
        return $prices;
    }


    /**
     * calculateOptimizedShipping function
     *
     * @param array $items
     * @param array $prices
     * @return void
     */
    protected function calculateOptimizedShipping($items, $prices)
    {
        $itemList = [];
        foreach ($items as $item) {
            if ($item->getProduct()->isVirtual() || $item->getParentItem()) continue;
            $stockItem = $item->getProduct()->getExtensionAttributes()->getStockItem();
            $minQtyPr  = $stockItem ? (float)$stockItem->getMinSaleQty() : 1;
            $qty = $item->getQty() / $minQtyPr;
            $this->logger->info("Item Qty: ".$item->getQty());
            $this->logger->info("MinQtyPr: ".$minQtyPr); 
            $this->logger->info("Updated Qty: ".$qty);
            $dimensions = $this->getProductDimensionById($item->getProduct()->getId());
            $dims = [$dimensions['length'], $dimensions['width'], $dimensions['height']];
            $weight = $item->getProduct()->getWeight();
            
            for ($i = 0; $i < $qty; $i++) {
                $itemList[] = [
                    'dims' => $dims,
                    'weight' => $weight,
                    'sku' => $item->getSku()
                ];
            }
        }

        usort($itemList, fn($a, $b) => max($b['dims']) <=> max($a['dims']));

        $solutions = [];
        foreach ($this->getBoxConditions() as $boxType => $box) {
            $remaining = $itemList;
            $boxesUsedTmp = [];

            while (count($remaining) > 0) {
                $fitIndices = $this->fitMultipleItemsInBox($remaining, $box);

                if (empty($fitIndices)) {
                    // this box type cannot handle all items
                    $boxesUsedTmp = [];
                    break;
                }

                $skus = [];
                foreach ($fitIndices as $idx) {
                    $skus[] = $remaining[$idx]['sku'];
                    unset($remaining[$idx]);
                }
                $remaining = array_values($remaining);

                $boxesUsedTmp[] = [
                    'box_name' => $boxType,
                    'skus' => $skus
                ];
            }

            if (!empty($boxesUsedTmp)) {
                $cost = 0;
                foreach ($boxesUsedTmp as $boxUsed) {
                    $cost += $prices[$boxUsed['box_name']] ?? 0;
                }
                $solutions[] = [
                    'cost' => $cost,
                    'packing' => $boxesUsedTmp
                ];
            }
        }

        if (!empty($solutions)) {
            usort($solutions, fn($a, $b) => $a['cost'] <=> $b['cost']);
            return $solutions[0]; // ✅ cheapest solution
        }

        return false;
    }



    /**
     * Fit multiple items in a box
     * Handles identical vs mixed items
     */
    /**
 * Fit multiple items in a box (2D: length × height)
 */
    protected function fitMultipleItemsInBox($items, $box)
    {
        $fitIndices = [];
        $totalWeight = 0;

        if (empty($items)) return $fitIndices;

        // Take the first item type (assuming items of same dims are grouped)
        $dims = $items[0]['dims'];
        $itemLength = $dims[0];
        $itemHeight = $dims[2]; // use length × height plane
        $itemWeight = $items[0]['weight'];

        $boxLength = $box['dims'][0];
        $boxHeight = $box['dims'][2];
        $boxWeight = $box['weight'];

        // Max items by area (length × height)
        $maxPerLayer = floor($boxLength / $itemLength) * floor($boxHeight / $itemHeight);

        if ($maxPerLayer <= 0) {
            return $fitIndices; // cannot fit even one
        }

        $remainingCapacity = min($maxPerLayer, count($items));

        foreach ($items as $index => $item) {
            if ($remainingCapacity <= 0) {
                break;
            }
            if ($totalWeight + $item['weight'] > $boxWeight) {
                break;
            }

            $fitIndices[] = $index;
            $totalWeight += $item['weight'];
            $remainingCapacity--;
        }

        return $fitIndices;
    }



    /**
     * getAllowedMethods function
     *
     * @return void
     */
    public function getAllowedMethods()
    {
        return [$this->_code => 'Optimized Shipping'];
    }

    /**
     * get Product Dimension By Id function
     *
     * @param int $productId
     * @return void
     */
    public function getProductDimensionById($productId)
    {
        /*
         * Fetches dimensions (largo_caja, ancho_caja, altura_caja) from the product.
         * Falls back to default config if product values are missing.
         */
        try {
            $product = $this->productRepository->getById($productId);
            $length = $product->getData('largo_caja') ?: $this->getConfigData('length');
            $width  = $product->getData('ancho_caja') ?: $this->getConfigData('width');
            $height = $product->getData('altura_caja') ?: $this->getConfigData('height');

            return [
                'length' => (float) $length,
                'width'  => (float) $width,
                'height' => (float) $height,
            ];
        } catch (\Magento\Framework\Exception\NoSuchEntityException $e) {
            return [
                'length' => $this->getConfigData('length'),
                'width'  => $this->getConfigData('width'),
                'height' => $this->getConfigData('height'),
            ];
        }
    }

    /**
     * canItemFitInBox function
     *
     * @param array $item
     * @param array $box
     * @return boolean
     */
    protected function canItemFitInBox($item, $box)
    {
        $dims = $item['dims'];
        return $dims[0] <= $box['dims'][0]
            && $dims[1] <= $box['dims'][1]
            && $dims[2] <= $box['dims'][2]
            && $item['weight'] <= $box['weight'];
    }

    /**
     * Get box configurations from system config
     *
     * Format in admin: 
     * caja_chica|30x30x30|25
     * caja_grande|55x55x55|70
     * pallet_chico|120x120x150|500
     * pallet_grande|120x120x180|1000
     *
     * @return array
     */
    protected function getBoxConditions()
    {
        if (!empty($this->boxCache)) {
            return $this->boxCache;
        }

        $raw = $this->scopeConfig->getValue(
            'carriers/WeightVolumeDimensionShipping/box_config',
            \Magento\Store\Model\ScopeInterface::SCOPE_STORE
        );
        $boxes = [];
        if (!$raw) return [];

        $lines = explode("\n", trim($raw));
        foreach ($lines as $line) {
            $line = trim($line);
            if (!$line || strpos($line, '|') === false) continue;

            list($name, $dims, $weight) = array_map('trim', explode('|', $line));

            if (preg_match('/^(\d+)[xX](\d+)[xX](\d+)$/', $dims, $matches)) {
                $boxes[$name] = [
                    'dims' => [(int)$matches[1], (int)$matches[2], (int)$matches[3]],
                    'weight' => (float)$weight,
                ];
            }
        }

        $this->boxCache = $boxes;
        return $boxes;
    }

    /**
     * formatPackedBoxSummary function
     *
     * @param array $packedBoxes
     * @return string
     */
    private function formatPackedBoxSummary(array $packedBoxes): string
    {
        $summary = [];

        foreach ($packedBoxes as $index => $box) {
            $boxNumber = $index + 1;
            $boxName = strtoupper(str_replace('_', ' ', $box['box_name']));

            // Group and count SKUs
            $skuCounts = array_count_values($box['skus']);

            // Format as SKU x Qty
            $skuParts = [];
            foreach ($skuCounts as $sku => $qty) {
                $skuParts[] = "{$sku} x {$qty}";
            }

            $skuList = implode(', ', $skuParts);
            // Add bold for box number and SKU label
            $summary[] = "BOX-{$boxNumber}: {$boxName}, SKU'S [{$skuList}]";
        }

        return implode(" ", $summary);
    }

    private function formatPackedBoxTypeSummary(array $packedBoxes): string
    {
        $boxCounts = [];

        foreach ($packedBoxes as $box) {
            $boxName = $box['box_name'];

            // Normalize to label format (e.g., "Pallet Grande")
            $label = ucwords(str_replace('_', ' ', $boxName));

            if (!isset($boxCounts[$label])) {
                $boxCounts[$label] = 0;
            }
            $boxCounts[$label]++;
        }

        $summaryParts = [];
        foreach ($boxCounts as $label => $count) {
            $summaryParts[] = "{$count}x{$label}";
        }

        return implode(', ', $summaryParts);
    }

}
