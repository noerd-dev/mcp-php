<?php

declare(strict_types=1);

namespace Noerd\Mcp\Tests\Fixtures;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Noerd\Traits\NoerdModel;

class ZzUuidNote extends Model
{
    use HasUuids;
    use NoerdModel;

    protected $table = 'zz_uuid_notes';

    protected $guarded = [];
}
