<?php

namespace Webkul\Shipping\Carriers;

use Illuminate\Support\Str;
use Webkul\Checkout\Facades\Cart;
use Webkul\Checkout\Models\CartShippingRate;

/**
 * "Pago contra entrega": only offered when the shipping city (or state) is one of the
 * configured cities, and charges that city's own flat rate per order.
 */
class CityCashOnDelivery extends AbstractShipping
{
    /**
     * Number of city / rate pairs in the admin configuration.
     */
    const CITY_SLOTS = 6;

    /**
     * Full shipping method code stored on the cart.
     */
    const METHOD_CODE = 'contraentrega_contraentrega';

    /**
     * Shipping method carrier code.
     *
     * @var string
     */
    protected $code = 'contraentrega';

    /**
     * Shipping method code.
     *
     * @var string
     */
    protected $method = self::METHOD_CODE;

    /**
     * Calculate rate.
     *
     * @return \Webkul\Checkout\Models\CartShippingRate|false
     */
    public function calculate()
    {
        if (! $this->isAvailable()) {
            return false;
        }

        $address = Cart::getCart()?->shipping_address;

        $rate = $this->rateFor($address?->city, $address?->state);

        if ($rate === null) {
            return false;
        }

        $cartShippingRate = new CartShippingRate;

        $cartShippingRate->carrier = $this->getCode();
        $cartShippingRate->carrier_title = $this->getConfigData('title');
        $cartShippingRate->method = $this->getMethod();
        $cartShippingRate->method_title = $this->getConfigData('title');
        $cartShippingRate->method_description = $this->getConfigData('description');
        $cartShippingRate->price = core()->convertPrice($rate);
        $cartShippingRate->base_price = $rate;

        return $cartShippingRate;
    }

    /**
     * Rate of the first configured city matching the address city or state, null if none.
     */
    public function rateFor(?string $city, ?string $state): ?float
    {
        $candidates = array_filter([self::normalizeCity($city), self::normalizeCity($state)]);

        if (! $candidates) {
            return null;
        }

        for ($slot = 1; $slot <= self::CITY_SLOTS; $slot++) {
            $configuredCity = self::normalizeCity($this->getConfigData('city_'.$slot));

            $rate = $this->getConfigData('rate_'.$slot);

            if (
                $configuredCity !== ''
                && is_numeric($rate)
                && in_array($configuredCity, $candidates, true)
            ) {
                return (float) $rate;
            }
        }

        return null;
    }

    /**
     * "Bogotá D.C.", "BOGOTA", " bogotá, d.c " => "bogota".
     */
    public static function normalizeCity(?string $value): string
    {
        $value = Str::lower(Str::ascii((string) $value));

        $value = trim(preg_replace('/[^a-z0-9]+/', ' ', $value));

        // Drop the "D.C." (Distrito Capital) suffix.
        return trim(preg_replace('/\s+d\s*c$/', '', $value));
    }

    /**
     * Whether this shipping method is switched on in the admin.
     */
    public static function isEnabled(): bool
    {
        return (bool) core()->getConfigData('sales.carriers.contraentrega.active');
    }
}
