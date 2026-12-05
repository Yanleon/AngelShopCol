<?php

return [
    'flatrate' => [
        'code'         => 'flatrate',
        'title'        => 'Flat Rate',
        'description'  => 'Flat Rate Shipping',
        'active'       => true,
        'default_rate' => '10',
        'type'         => 'per_unit',
        'class'        => 'Webkul\Shipping\Carriers\FlatRate',
    ],

    'free' => [
        'code'         => 'free',
        'title'        => 'Free Shipping',
        'description'  => 'Free Shipping',
        'active'       => true,
        'default_rate' => '0',
        'class'        => 'Webkul\Shipping\Carriers\Free',
    ],

    'contraentrega' => [
        'code'        => 'contraentrega',
        'title'       => 'Pago contra entrega',
        'description' => 'Pagas el pedido y el envío al recibir.',
        'active'      => false,
        'class'       => 'Webkul\Shipping\Carriers\CityCashOnDelivery',
    ],
];
