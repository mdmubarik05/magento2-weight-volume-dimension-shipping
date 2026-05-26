<?php
/**
 * Copyright © magento All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Mubarik\WeightVolumeDimensionShipping\Observer\Sales;

use \Magento\Framework\Event\Observer;
use \Magento\Framework\Event\ObserverInterface;

class OrderPlaceAfter implements ObserverInterface
{

    /**
     * @var \Magento\Checkout\Model\Session
     */
    protected $checkoutSession;

    /**
     * __construct function
     *
     * @param \Magento\Checkout\Model\Session $checkoutSession
     */
    public function __construct(
        \Magento\Checkout\Model\Session $checkoutSession
    ) {
        $this->checkoutSession = $checkoutSession;
    }

    /**
     * Execute observer
     *
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        $order = $observer->getEvent()->getOrder();
        $shippingMethod = $order->getShippingMethod();

        if (strpos($shippingMethod, 'WeightVolumeDimensionShipping') !== false) {
            $selectedBox = $this->checkoutSession->getDimbasedSelectedBox();
            if ($selectedBox) {
                $order->addCommentToStatusHistory(__('<strong>Shipping Boxes:</strong><br> %1', $selectedBox));
                $order->setData('sap_flat_ship_box_type', 'Shipping Boxes: ' . $selectedBox);
                $order->save();
            }
        }
    }
}

