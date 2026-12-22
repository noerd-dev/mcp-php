<?php

declare(strict_types=1);

namespace Noerd\Mcp\Models;

use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;
use Noerd\Mcp\Http\Middleware\ActAsNoerdUser;
use Noerd\Models\NoerdUser;

/**
 * A noerd user as Passport sees them, backing only the `noerd-mcp` guard; {@see ActAsNoerdUser} turns it back.
 */
class McpUser extends NoerdUser implements OAuthenticatable
{
    use HasApiTokens;

    /** The class name would derive `mcp_users`. */
    protected $table = 'noerd_users';
}
