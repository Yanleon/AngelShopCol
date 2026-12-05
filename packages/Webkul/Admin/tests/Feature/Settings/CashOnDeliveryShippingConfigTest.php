<?php

use Webkul\Core\Models\CoreConfig;

use function Pest\Laravel\get;
use function Pest\Laravel\post;

it('shows the cash on delivery shipping section with six city / rate pairs', function () {
    $this->loginAsAdmin();

    get(route('admin.configuration.index', ['slug' => 'sales', 'slug2' => 'carriers']))
        ->assertOk()
        ->assertSeeText('Pago contra entrega')
        ->assertSee('sales[carriers][contraentrega][city_6]', false)
        ->assertSee('sales[carriers][contraentrega][rate_6]', false);
});

it('never sends a rule the browser validator does not know (it blocked the save button)', function () {
    $section = collect(config('core'))->firstWhere('key', 'sales.carriers.contraentrega');

    // Browser-side rules come from VeeValidate, which has no "nullable".
    foreach ($section['fields'] as $field) {
        expect((string) ($field['validation'] ?? ''))->not->toContain('nullable');
    }
});

it('saves the section with only two cities and the other slots empty', function () {
    $this->loginAsAdmin();

    $section = collect(config('core'))->firstWhere('key', 'sales.carriers.contraentrega');

    $values = [
        'title'       => 'Pago contra entrega',
        'description' => 'Pagas al recibir',
        'active'      => 1,
        'city_1'      => 'Bogotá',
        'rate_1'      => '8.000',
        'city_2'      => 'Soacha',
        'rate_2'      => '12000',
    ];

    foreach (range(3, 6) as $slot) {
        $values['city_'.$slot] = '';
        $values['rate_'.$slot] = '';
    }

    post(route('admin.configuration.store', ['slug' => 'sales', 'slug2' => 'carriers']), [
        'keys'    => [json_encode($section)],
        'sales'   => ['carriers' => ['contraentrega' => $values]],
        // Hidden fields the real form always sends.
        'channel' => core()->getDefaultChannelCode(),
        'locale'  => app()->getLocale(),
    ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect(CoreConfig::where('code', 'sales.carriers.contraentrega.city_2')->value('value'))->toBe('Soacha')
        ->and(CoreConfig::where('code', 'sales.carriers.contraentrega.rate_1')->value('value'))->toBe('8.000');
});
