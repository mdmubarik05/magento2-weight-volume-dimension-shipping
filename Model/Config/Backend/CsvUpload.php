<?php
namespace Mubarik\WeightVolumeDimensionShipping\Model\Config\Backend;

use Magento\Config\Model\Config\Backend\File;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Store\Model\StoreManagerInterface;

class CsvUpload extends File
{
    /**
     * Target file name for the uploaded CSV
     */
    CONST TARGET_FILENAME = 'weight-volume-shipping-rates';

    /**
     * Define the upload directory.
     */
    protected function _getUploadDir()
    {
        return $this->_mediaDirectory->getAbsolutePath($this->getUploadDir());
    }

    /**
     * Relative path to the upload directory
     */
    protected function getUploadDir()
    {
        return 'WeightVolumeDimensionShipping';
    }

    /**
     * Allowed file extensions
     */
    protected function _getAllowedExtensions()
    {
        return ['csv'];
    }

    /**
     * Add scope info to the file name
     */
    protected function addScopeInfo()
    {
        return true;
    }

    public function beforeSave()
    {  
        /** @var \Magento\Store\Model\StoreManagerInterface $storeManager */
        $storeManager = \Magento\Framework\App\ObjectManager::getInstance()
        ->get(\Magento\Store\Model\StoreManagerInterface::class);

        $scope = $this->getScope();
        $scopeId = $this->getScopeId();

        // Ensure we only process for websites
        if ($scope !== 'websites') {
            return parent::beforeSave();
        }
        // Get website code for the given scope ID
        $website = $storeManager->getWebsite($scopeId);
        $websiteCode = $website->getCode();

        // Unique filename per website
        $targetFilename = self::TARGET_FILENAME.'-' . $websiteCode . '.csv';

        // delete the file if 'delete' is set
        if($this->getValue('delete') && $this->getValue('delete') == 1) {
            $this->deleteCsvFile($websiteCode);
            $this->setValue(''); // This clears the config value
            return parent::beforeSave();
        }
        if (isset($_FILES['groups']['tmp_name']['WeightVolumeDimensionShipping']['fields']['rate_csv_file']['value']) &&
            $_FILES['groups']['tmp_name']['WeightVolumeDimensionShipping']['fields']['rate_csv_file']['value']) {
            // Ensure the upload directory exists
            // Remove existing file if it exists
            if ($this->_mediaDirectory->isExist($this->_getUploadDir() . '/' . $targetFilename)) {
                $this->_mediaDirectory->delete($this->_getUploadDir() . '/' . $targetFilename);
            }

            // Move uploaded file to target location with fixed name
            $tmpFile = $_FILES['groups']['tmp_name']['WeightVolumeDimensionShipping']['fields']['rate_csv_file']['value'];
            $this->_mediaDirectory->writeFile($this->_getUploadDir() . '/' . $targetFilename, file_get_contents($tmpFile));
            // Set value to the fixed filename
            $this->setValue($targetFilename);
        } else {
            $this->unsValue();
        }
        
        return $this;
    }

    /**
     * Delete the uploaded CSV file from the upload directory.
     *
     * @param string $websiteCode
     * @return bool True if deleted, false if not found.
     */
    public function deleteCsvFile($websiteCode)
    {
        $targetFilename = self::TARGET_FILENAME.'-' . $websiteCode . '.csv';
        $fileDir = $this->_getUploadDir(). '/'.$targetFilename;
        if ($this->_mediaDirectory->isExist($fileDir)) {
            $this->_mediaDirectory->delete($fileDir);
            return true;
        }
        return false;
    }

}
