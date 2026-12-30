<?php

declare(strict_types=1);

use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return static function (RoutingConfigurator $routes): void {
    $routes->import(Stijnhau\LegalBundle\Controller\AdminLegalController::class, 'attribute');
};
