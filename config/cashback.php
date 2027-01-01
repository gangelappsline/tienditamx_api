<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Porcentaje de cashback para clientes registrados
    |--------------------------------------------------------------------------
    |
    | Porcentaje del total de la orden que se acumula como beneficio para el
    | cliente. Se aplica únicamente cuando la orden está relacionada a un
    | cliente; las ventas sin cliente no generan cashback.
    |
    */

    'rate' => (float) env('CASHBACK_RATE', 5),

];
