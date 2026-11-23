<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Crawler (Node.js + Playwright)
    |--------------------------------------------------------------------------
    | Binaire Node utilisé pour exécuter crawler/index.js.
    | Surchargable via la variable d'environnement CRAWLER_NODE_BINARY.
    */
    'node_binary' => env('CRAWLER_NODE_BINARY', 'node'),
];
