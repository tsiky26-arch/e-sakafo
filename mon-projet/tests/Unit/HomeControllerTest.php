<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Utils\Config;
use App\Controller\HomeController;
use flight\Engine;
use PHPUnit\Framework\TestCase;

class HomeControllerTest extends TestCase
{
    public function testIndexRedirectsToClientList(): void
    {
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['redirect'])
            ->getMock();

        $app->expects($this->once())
            ->method('redirect')
            ->with('/clients');

        $config = new Config(['app' => ['base_url' => '/']]);

        $controller = new HomeController($app, $config);
        $controller->index();
    }
}
