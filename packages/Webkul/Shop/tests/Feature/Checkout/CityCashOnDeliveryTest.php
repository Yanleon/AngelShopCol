<?php

use Webkul\Checkout\Models\Cart;
use Webkul\Checkout\Models\CartItem;
use Webkul\Core\Models\CoreConfig;
use Webkul\Customer\Models\CustomerAddress;
use Webkul\Faker\Helpers\Product as ProductFaker;
use Webkul\Payment\Facades\Payment;
use Webkul\Payment\Payment as PaymentService;
use Webkul\Shipping\Carriers\CityCashOnDelivery;

use function Pest\Laravel\postJson;

function codConfig(string $field, $value, bool $localeBased = false): void
{
    CoreConfig::query()->where('code', 'sales.carriers.contraentrega.'.$field)->delete();

    CoreConfig::create([
        'code'         => 'sales.carriers.contraentrega.'.$field,
        'value'        => $value,
        'channel_code' => core()->getDefaultChannelCode(),
        'locale_code'  => $localeBased ? app()->getLocale() : null,
    ]);
}

/**
 * Bogotá 8000, Soacha 12000, active.
 */
function enableCodForBogotaAndSoacha(): void
{
    codConfig('active', 1);
    codConfig('title', 'Pago contra entrega', true);
    codConfig('description', 'Pagas al recibir', true);
    codConfig('city_1', 'Bogotá');
    codConfig('rate_1', 8000);
    codConfig('city_2', 'Soacha');
    codConfig('rate_2', 12000);
    codConfig('city_3', 'Chía');
    codConfig('rate_3', 'gratis'); // not a number: ignored
}

/**
 * Guest cart with one stockable product, shipping to the given city/state.
 */
function cartShippingTo(string $city, string $state)
{
    // Above the store's minimum order amount ($20.000).
    $product = (new ProductFaker([
        'attributes'      => [11 => 'price', 26 => 'guest_checkout'],
        'attribute_value' => [
            'price'          => ['float_value' => 50000],
            'guest_checkout' => ['boolean_value' => true],
        ],
    ]))->getSimpleProductFactory()->create();

    $cart = Cart::factory()->create();

    CartItem::factory()->create([
        'cart_id'             => $cart->id,
        'product_id'          => $product->id,
        'sku'                 => $product->sku,
        'quantity'            => 1,
        'name'                => $product->name,
        'price'               => $product->price,
        'price_incl_tax'      => $product->price,
        'base_price'          => $product->price,
        'base_price_incl_tax' => $product->price,
        'total'               => $product->price,
        'total_incl_tax'      => $product->price,
        'base_total'          => $product->price,
        'weight'              => 1,
        'total_weight'        => 1,
        'base_total_weight'   => 1,
        'type'                => $product->type,
        'additional'          => ['product_id' => $product->id, 'quantity' => 1],
    ]);

    cart()->setCart($cart);

    cart()->collectTotals();

    return postJson(route('shop.checkout.onepage.addresses.store'), [
        'billing' => [
            ...CustomerAddress::factory()->create()->toArray(),
            'city'             => $city,
            'state'            => $state,
            'use_for_shipping' => 1,
            'address'          => ['Calle 1 # 2-3'],
        ],
    ])->assertOk();
}

it('normalizes how customers write the city', function () {
    expect(CityCashOnDelivery::normalizeCity('Bogotá D.C.'))->toBe('bogota')
        ->and(CityCashOnDelivery::normalizeCity(' BOGOTA, d.c '))->toBe('bogota')
        ->and(CityCashOnDelivery::normalizeCity('Bogota DC'))->toBe('bogota')
        ->and(CityCashOnDelivery::normalizeCity('Soacha'))->toBe('soacha')
        ->and(CityCashOnDelivery::normalizeCity(null))->toBe('');
});

it('reads rates the way they are typed in Colombia', function () {
    expect(CityCashOnDelivery::parseRate('8000'))->toBe(8000.0)
        ->and(CityCashOnDelivery::parseRate('8.000'))->toBe(8000.0)
        ->and(CityCashOnDelivery::parseRate('$ 12.000'))->toBe(12000.0)
        ->and(CityCashOnDelivery::parseRate('12,000'))->toBe(12000.0)
        ->and(CityCashOnDelivery::parseRate(''))->toBeNull()
        ->and(CityCashOnDelivery::parseRate(null))->toBeNull()
        ->and(CityCashOnDelivery::parseRate('gratis'))->toBeNull();
});

it('charges each configured city its own rate, matching city or state', function () {
    enableCodForBogotaAndSoacha();

    $carrier = new CityCashOnDelivery;

    expect($carrier->rateFor('Bogota', null))->toBe(8000.0)
        ->and($carrier->rateFor('SOACHA', 'Cundinamarca'))->toBe(12000.0)
        ->and($carrier->rateFor('Usaquén', 'Bogotá D.C.'))->toBe(8000.0)
        ->and($carrier->rateFor('Medellín', 'Antioquia'))->toBeNull()
        ->and($carrier->rateFor('Chía', 'Cundinamarca'))->toBeNull();
});

it('ties cash on delivery payment to the cash on delivery shipping', function () {
    $methods = [['method' => 'cashondelivery'], ['method' => 'epayco'], ['method' => 'moneytransfer']];

    expect(array_column(PaymentService::filterForShippingMethod($methods, CityCashOnDelivery::METHOD_CODE), 'method'))
        ->toBe(['cashondelivery'])
        ->and(array_column(PaymentService::filterForShippingMethod($methods, 'flatrate_flatrate'), 'method'))
        ->toBe(['epayco', 'moneytransfer']);
});

it('leaves payment methods untouched while the shipping method is switched off', function () {
    codConfig('active', 0);

    expect(Payment::getCheckoutPaymentMethods('flatrate_flatrate'))
        ->toBe(Payment::getPaymentMethods());
});

it('offers cash on delivery shipping in Bogotá with its rate and then only cash on delivery payment', function () {
    enableCodForBogotaAndSoacha();

    cartShippingTo('Bogotá', 'Bogotá D.C.')
        ->assertJsonPath('data.shippingMethods.contraentrega.rates.0.method', CityCashOnDelivery::METHOD_CODE)
        ->assertJsonPath('data.shippingMethods.contraentrega.rates.0.base_price', 8000);

    $payments = postJson(route('shop.checkout.onepage.shipping_methods.store'), [
        'shipping_method' => CityCashOnDelivery::METHOD_CODE,
    ])->assertOk()->json('payment_methods');

    expect(array_column($payments, 'method'))->toBe(['cashondelivery']);
});

it('does not offer cash on delivery shipping outside the configured cities', function () {
    enableCodForBogotaAndSoacha();

    cartShippingTo('Medellín', 'Antioquia')
        ->assertJsonMissingPath('data.shippingMethods.contraentrega');

    $payments = postJson(route('shop.checkout.onepage.shipping_methods.store'), [
        'shipping_method' => 'flatrate_flatrate',
    ])->assertOk()->json('payment_methods');

    expect(array_column($payments, 'method'))->not->toContain('cashondelivery');
});

it('rejects an order that pays by card with cash on delivery shipping', function () {
    enableCodForBogotaAndSoacha();

    cartShippingTo('Soacha', 'Cundinamarca');

    postJson(route('shop.checkout.onepage.shipping_methods.store'), [
        'shipping_method' => CityCashOnDelivery::METHOD_CODE,
    ])->assertOk();

    postJson(route('shop.checkout.onepage.payment_methods.store'), [
        'payment' => ['method' => 'moneytransfer'],
    ])->assertOk();

    // The card/transfer payment was stored, so the rejection below comes from the new rule.
    expect(cart()->getCart()->refresh()->payment->method)->toBe('moneytransfer');

    postJson(route('shop.checkout.onepage.orders.store'))
        ->assertStatus(500)
        ->assertJsonPath('message', trans('shop::app.checkout.cart.specify-payment-method'));
});
