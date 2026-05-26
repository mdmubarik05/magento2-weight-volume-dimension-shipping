<?php
namespace Mubarik\WeightVolumeDimensionShipping\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class PackingStrategy implements OptionSourceInterface
{
    /**
     * Get options
     *
     * @return array
     */
    public function toOptionArray()
    {
        return [
            ['value' => 'auto', 'label' => __('Auto - Best Strategy')],
            ['value' => 'cost_efficient', 'label' => __('Cost Efficient')],
            ['value' => 'volume_efficient', 'label' => __('Volume Efficient')],
            ['value' => 'hybrid', 'label' => __('Hybrid')],
            ['value' => 'advanced', 'label' => __('Advanced')],
            ['value' => 'weight_optimized', 'label' => __('Weight Optimized')]
        ];
    }
}
