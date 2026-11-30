<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Langganan notifikasi push satu perangkat (Web Push). Endpoint tidak pernah ditampilkan. */
class PushSubscription extends Model
{
    use BelongsToSchool, HasUuids;

    protected $fillable = ['school_id', 'user_id', 'endpoint', 'endpoint_hash', 'public_key', 'auth_token'];

    protected $hidden = ['endpoint', 'public_key', 'auth_token'];
}
