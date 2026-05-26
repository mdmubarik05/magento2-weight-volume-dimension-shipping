<?php
namespace Mubarik\WeightVolumeDimensionShipping\Block\Adminhtml\System\Config\Form\Field;

use Magento\Config\Block\System\Config\Form\Field as MagentoFile;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\App\Filesystem\DirectoryList;

class File extends MagentoFile
{
    /**
     * @var \Magento\Framework\Filesystem\Directory\ReadInterface
     */
    protected $mediaDirectory;

    /**
     * @var string
     */
    protected $uploadDir = 'WeightVolumeDimensionShipping';

    public function __construct(
        \Magento\Backend\Block\Template\Context $context,
        \Magento\Framework\Filesystem $filesystem,
        array $data = []
    ) {
        $this->mediaDirectory = $filesystem->getDirectoryRead(DirectoryList::MEDIA);
        parent::__construct($context, $data);
    }

    /**
     * Render element html
     */
    protected function _getElementHtml(AbstractElement $element)
    {
        $value = $element->getValue();

        // Check if file actually exists
        if ($value) {
            $filePath = $this->uploadDir . '/' . ltrim($value, '/');
            if (!$this->mediaDirectory->isExist($filePath)) {
                // File doesn't exist anymore, remove value so "Delete File" checkbox doesn't show
                $element->setValue('');
            }
        }

        return parent::_getElementHtml($element);
    }
}
