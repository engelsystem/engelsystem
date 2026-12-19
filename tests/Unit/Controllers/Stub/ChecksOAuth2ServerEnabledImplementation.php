<?php

declare(strict_types=1);

namespace Engelsystem\Test\Unit\Controllers\Stub;

use Engelsystem\Controllers\BaseController;
use Engelsystem\Controllers\OAuth2\ChecksOAuth2ServerEnabled;

class ChecksOAuth2ServerEnabledImplementation extends BaseController
{
    use ChecksOAuth2ServerEnabled;
}
