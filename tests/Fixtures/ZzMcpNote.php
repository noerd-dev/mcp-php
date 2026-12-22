<?php

declare(strict_types=1);

namespace Noerd\Mcp\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Noerd\Traits\NoerdModel;

class ZzMcpNote extends Model
{
    use NoerdModel;

    protected $table = 'zz_mcp_notes';

    protected $guarded = [];
}
