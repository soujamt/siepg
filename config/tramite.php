<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Fuentes de las constancias
    |--------------------------------------------------------------------------
    |
    | El texto va en Carlito, que está en el proyecto. El título va en Impact, de Microsoft, que no va en el
    | repositorio: en Ubuntu se instala con `sudo apt install ttf-mscorefonts-installer`, o se copia impact.ttf de
    | C:\Windows\Fonts a esta carpeta con `php artisan tramite:fuentes --desde=CARPETA`. Sin Impact, el título
    | sale en DejaVu Sans negrita (App\Services\Tramite\FuentesConstancia).
    |
    */

    'fuentes' => env('TRAMITE_FUENTES') ?: storage_path('app/fuentes'),

    // Donde más se busca Impact, también en una carpeta adentro: Windows, Ubuntu (ttf-mscorefonts-installer la deja
    // en /usr/share/fonts/truetype/msttcorefonts) y macOS
    'fuentes_del_sistema' => [
        'C:/Windows/Fonts',
        '/usr/share/fonts/truetype',
        '/usr/share/fonts/TTF',
        '/usr/local/share/fonts',
        '/Library/Fonts',
        '/System/Library/Fonts/Supplemental',
    ],

];
