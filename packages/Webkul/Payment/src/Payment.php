<?php

namespace Webkul\Payment;

use Illuminate\Support\Facades\Config;
use Webkul\Shipping\Carriers\CityCashOnDelivery;

class Payment
{
    /**
     * Cash on delivery payment method code.
     */
    const CASH_ON_DELIVERY = 'cashondelivery';

    /**
     * Returns all supported payment methods
     *
     * @return array
     */
    public function getSupportedPaymentMethods()
    {
        return [
            'payment_methods'  => $this->getPaymentMethods(),
        ];
    }

    /**
     * Returns all supported payment methods
     *
     * @return array
     */
    public function getPaymentMethods()
    {
        $paymentMethods = [];

        foreach (Config::get('payment_methods') as $paymentMethodConfig) {
            $paymentMethod = app($paymentMethodConfig['class']);

            if ($paymentMethod->isAvailable()) {
                $paymentMethods[] = [
                    'method'       => $paymentMethod->getCode(),
                    'method_title' => $paymentMethod->getTitle(),
                    'description'  => $paymentMethod->getDescription(),
                    'sort'         => $paymentMethod->getSortOrder(),
                    'image'        => $paymentMethod->getImage(),
                ];
            }
        }

        usort($paymentMethods, function ($a, $b) {
            if ($a['sort'] == $b['sort']) {
                return 0;
            }

            return ($a['sort'] < $b['sort']) ? -1 : 1;
        });

        return $paymentMethods;
    }

    /**
     * Payment methods offered at the store checkout for the given shipping method.
     * Admin screens (transactions, admin orders) keep using getPaymentMethods(), unfiltered.
     */
    public function getCheckoutPaymentMethods(?string $shippingMethod): array
    {
        $paymentMethods = $this->getPaymentMethods();

        if (! CityCashOnDelivery::isEnabled()) {
            return $paymentMethods;
        }

        return self::filterForShippingMethod($paymentMethods, $shippingMethod);
    }

    /**
     * Ties cash on delivery to the "Pago contra entrega" shipping method: with it, only cash on
     * delivery is offered; with any other shipping method, cash on delivery is hidden.
     */
    public static function filterForShippingMethod(array $paymentMethods, ?string $shippingMethod): array
    {
        $isCodShipping = $shippingMethod === CityCashOnDelivery::METHOD_CODE;

        return array_values(array_filter(
            $paymentMethods,
            fn ($paymentMethod) => ($paymentMethod['method'] === self::CASH_ON_DELIVERY) === $isCodShipping
        ));
    }

    /**
     * Returns payment redirect url if have any
     *
     * @param  \Webkul\Checkout\Contracts\Cart  $cart
     * @return string
     */
    public function getRedirectUrl($cart)
    {
        $payment = app(Config::get('payment_methods.'.$cart->payment->method.'.class'));

        return $payment->getRedirectUrl();
    }

    /**
     * Returns payment method additional information
     *
     * @param  string  $code
     * @return array
     */
    public static function getAdditionalDetails($code)
    {
        $paymentMethodClass = app(Config::get('payment_methods.'.$code.'.class'));

        return $paymentMethodClass->getAdditionalDetails();
    }
}
