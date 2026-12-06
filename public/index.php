<?php

declare(strict_types=1);

use DI\ContainerBuilder;
use Dotenv\Dotenv;
use Dotenv\Repository\Adapter\PutenvAdapter;
use Dotenv\Repository\RepositoryBuilder;
use Slim\Factory\AppFactory;

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/vendor/autoload.php';

// 1. Entorno ------------------------------------------------------------------
// Las variables reales del sistema/servidor tienen prioridad sobre .env (12-factor).
$envRepository = RepositoryBuilder::createWithDefaultAdapters()
    ->addReader(PutenvAdapter::class)
    ->immutable()
    ->make();
Dotenv::create($envRepository, BASE_PATH)->safeLoad();

// 2. Contenedor de dependencias (PHP-DI con autowiring) -----------------------
$containerBuilder = new ContainerBuilder();
$containerBuilder->useAutowiring(true);
$containerBuilder->addDefinitions(BASE_PATH . '/src/Config/container.php');

if (($_ENV['APP_ENV'] ?? 'production') === 'production') {
    $containerBuilder->enableCompilation(BASE_PATH . '/var/cache/di');
}

$container = $containerBuilder->build();

/** @var array<string, mixed> $settings */
$settings = $container->get('settings');
date_default_timezone_set($settings['app']['timezone']);

// 3. Aplicación Slim ----------------------------------------------------------
AppFactory::setContainer($container);
$app = AppFactory::create();
$app->setBasePath($settings['app']['base_path']);

(require BASE_PATH . '/src/Config/middleware.php')($app);
(require BASE_PATH . '/src/Config/routes.php')($app);

$app->run();
