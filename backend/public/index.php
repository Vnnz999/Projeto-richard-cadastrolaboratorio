<?php

declare(strict_types=1);

use App\Bootstrap;
use App\Http\ResponseEmitter;

require __DIR__ . '/../src/autoload.php';

$response = (new Bootstrap())->handle();

ResponseEmitter::emit($response);
