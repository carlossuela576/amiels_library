<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

App\Core\App::handle(App\Core\Request::capture())->send();
