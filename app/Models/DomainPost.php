<?php
/**
 * © 2025 Hangzhou Domain Zones Technology Co., Ltd.,     All rights reserved.
 * Author: Lican Huang
 *
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 * License: Dual Licensed – GPLv3 or Commercial
 */

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Class DomainPost
 *
 * @property string $post_title
 * @property int $post_author
 * @property int $revised_author
 * @property int $id
 * @property string $post_content
 * @property Carbon $post_date
 * @property Carbon $updated_at
 * @property string $post_status
 * @property string $ip
 * @property string $md5code
 * @property string $rights
 * @property string $comment_rights
 * @property bool $canzip
 *
 * @package App\Models
 */
class DomainPost extends Model
{
    protected $table = 'domain_posts';
    protected $primaryKey = 'id';
    public $incrementing = true;
    public $timestamps = false;

    protected $casts = [
        'post_author' => 'int',
        'revised_author' => 'int',
        'post_status' => 'int',
        'post_date' => 'datetime',
        'updated_at' => 'datetime',
        'canzip' => 'bool',
    ];

    protected $fillable = [
        'post_title',
        'post_author',
        'revised_author',
        'post_content',
        'post_date',
        'updated_at',
        'post_status',
        'ip',
        'md5code',
        'rights',
        'comment_rights',
        'canzip',
        'local_file',
    ];

    public function postgroups()
    {
        return $this->hasMany(DomainPostId::class, 'postid', 'id');
    }

    public function modifiedBy()
    {
        return $this->belongsTo(User::class, 'revised_author');
    }

    public function reversions()
    {
        return $this->hasMany(PostReversion::class, 'postid');
    }
}
