<?php
namespace Mubarik\WeightVolumeDimensionShipping\Block\Adminhtml\System\Config;

use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\UrlInterface;

class ExportCsvButton extends Field
{
    protected $_template = 'Mubarik_WeightVolumeDimensionShipping::system/config/exportcsvbutton.phtml';

    /**
     * @var UrlInterface
     */
    protected $urlBuilder;

    /**
     * Constructor
     */
    public function __construct(
        Context $context,
        array $data = []
    ) {
        $this->urlBuilder = $context->getUrlBuilder();
        parent::__construct($context, $data);
    }

    /**
     * Render button HTML
     *
     * @param AbstractElement $element
     * @return string
     */
    protected function _getElementHtml(AbstractElement $element)
    {
        return $this->_toHtml();
    }

    /**
     * Get Export URL with website ID param
     *
     * @return string
     */
    public function getExportUrl()
    {
        $websiteId = $this->getRequest()->getParam('website') ?? 0;
        return $this->urlBuilder->getUrl(
            'WeightVolumeDimensionShipping/config/exportcsv',
            ['website' => $websiteId]
        );
    }
}
