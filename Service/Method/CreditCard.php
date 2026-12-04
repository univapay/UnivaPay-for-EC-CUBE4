<?php

namespace Plugin\UnivaPay\Service\Method;

use Eccube\Entity\Order;
use Eccube\Service\Payment\PaymentMethodInterface;
use Eccube\Service\Payment\PaymentResult;
use Symfony\Component\Form\FormInterface;

/**
 * クレジットカード(トークン決済)の決済処理を行う.
 *
 * Widget payments complete through PaymentController; core checkout only reaches here on a direct post.
 */
class CreditCard implements PaymentMethodInterface
{
    /**
     * @var Order
     */
    protected $Order;

    /**
     * @var FormInterface
     */
    protected $form;

    public function verify()
    {
        $result = new PaymentResult();
        $result->setSuccess(true);

        return $result;
    }

    public function apply()
    {
        return null;
    }

    /**
     * Core rolls back the request transaction on failure.
     */
    public function checkout()
    {
        $result = new PaymentResult();
        $result->setSuccess(false);
        $result->setErrors([trans('univa_pay.shopping.checkout.error')]);

        return $result;
    }

    public function setFormType(FormInterface $form)
    {
        $this->form = $form;
    }

    public function setOrder(Order $Order)
    {
        $this->Order = $Order;
    }
}
