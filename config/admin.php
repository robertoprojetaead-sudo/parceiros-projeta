<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Administrador inicial
    |--------------------------------------------------------------------------
    |
    | Usado só pelo AdminUserSeeder para provisionar o primeiro Administrador
    | de uma instância nova. Ler daqui (em vez de env() direto no seeder)
    | garante que os valores continuam disponíveis com o config cacheado.
    |
    */

    'name' => env('ADMIN_NAME'),
    'email' => env('ADMIN_EMAIL'),
    'password' => env('ADMIN_PASSWORD'),

];
