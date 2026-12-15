<?php

if (! defined('BASEPATH')) {
    exit('No direct script access allowed');
}

$route['api/docs'] = 'api_docs/index';
$route['api/docs/openapi.json'] = 'api_docs/openapi';
$route['api/v2'] = 'api_v2/index';
$route['api/v2/(.+)'] = 'api_v2/index';

// A v1 saiu na v6. Os controllers dela podem ter ficado no servidor (o atualizador
// de uma 5.x só sobrescreve arquivos) e o CodeIgniter os acharia pela pasta, mesmo
// sem rota: esta rota responde 404 antes disso.
$route['api/v1(/.*)?'] = 'api_v2/removida';
