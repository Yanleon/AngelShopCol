<?php

use function Pest\Laravel\get;

it('shows the cash on delivery shipping section with six city / rate pairs', function () {
    $this->loginAsAdmin();

    get(route('admin.configuration.index', ['slug' => 'sales', 'slug2' => 'carriers']))
        ->assertOk()
        ->assertSeeText('Pago contra entrega')
        ->assertSee('sales[carriers][contraentrega][city_6]', false)
        ->assertSee('sales[carriers][contraentrega][rate_6]', false);
});
