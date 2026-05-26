<?php
namespace Mubarik\WeightVolumeDimensionShipping\Controller\Adminhtml\Config;

use Magento\Backend\App\Action;
use Magento\Framework\App\Response\Http\FileFactory;
use Magento\Framework\Filesystem;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Store\Model\WebsiteRepository;

class Exportcsv extends Action
{
    /**
     * @var FileFactory
     */
    protected $fileFactory;

    /**
     * @var Filesystem
     */
    protected $filesystem;

    /**
     * @var WebsiteRepository
     */
    protected $websiteRepository;


    public function __construct(
        Action\Context $context,
        FileFactory $fileFactory,
        Filesystem $filesystem,
        WebsiteRepository $websiteRepository
    ) {
        $this->fileFactory = $fileFactory;
        $this->filesystem = $filesystem;
        $this->websiteRepository = $websiteRepository;
        parent::__construct($context);
    }

    public function execute()
    {
        $websiteId = $this->getRequest()->getParam('website');
        $websiteCode = $this->websiteRepository->getById($websiteId)->getCode();
        $fileName = 'weight-volume-shipping-rates'.'-' . $websiteCode . '.csv';
        $relativeFilePath = 'WeightVolumeDimensionShipping/' . $fileName;

        $mediaDirectory = $this->filesystem->getDirectoryRead(DirectoryList::MEDIA);
        $absoluteFilePath = $mediaDirectory->getAbsolutePath($relativeFilePath);

        if (!$mediaDirectory->isExist($relativeFilePath)) {
            $this->messageManager->addErrorMessage(__('File does not exist.'));
            return $this->resultFactory->create(\Magento\Framework\Controller\ResultFactory::TYPE_REDIRECT)
                ->setPath('*/*/');
        }

        return $this->fileFactory->create(
            $fileName,
            [
                'type' => 'filename',
                'value' => $relativeFilePath,
                'rm' => false,
            ],
            DirectoryList::MEDIA,
            'text/csv'
        );
    }

    protected function _isAllowed()
    {
        return $this->_authorization->isAllowed('Mubarik_WeightVolumeDimensionShipping::exportcsv');
    }
}
