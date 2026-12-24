<?php
/**
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ApiToken extends Model
{
    protected $fillable=['user_id','name','type','token_hash','audience','scopes','ip','user_agent','last_used_at','expires_at','is_revoked'];
    protected $casts=['scopes'=>'array','last_used_at'=>'datetime','expires_at'=>'datetime','is_revoked'=>'boolean'];
    public function user() { return $this->belongsTo(User::class); }
}
