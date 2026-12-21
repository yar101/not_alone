<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Feature Flags (Route & UI Guards)
    |--------------------------------------------------------------------------
    |
    | Быстрое включение/отключение модулей без удаления кода.
    | На роуты вешается middleware: ->middleware('feature:<key>')
    | На фронтенде проверяется через: page.props.features?.<key>
    |
    */
    'donations' => (bool) env('FEATURE_DONATIONS_ENABLED', false),
];
