<?php
/**
 * © 2025 Hangzhou Domain Zones Technology Co., Ltd.,     All rights reserved.
 * Author: Lican Huang
 * 
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 * License: Dual Licensed – GPLv3 or Commercial
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * As an alternative to GPLv3, commercial licensing is available for organizations
 * or individuals requiring proprietary usage, private modifications, or support.
 *
 * Contact: yvsoucom@gmail.com
 * GPL License: https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace App\Models;

use App\Services\DomainService;
use App\Services\LocaleService;
use Illuminate\Database\Eloquent\Model;

/**
 * Class DomainTree
 * 
 * @property string $domain_dict_name
 * @property int $id
 * @property int $lang
 * @property string $description
 *
 * @package App\Models
 */
class DomainTree extends Model
{
 
    protected $table = 'domain_trees';
    // The database uses (id, lang) as a composite primary key. This model is
    // currently used for reads; writes must use the query builder with both keys.
    protected $primaryKey = ['id', 'lang'];
    public $incrementing = false;
    protected $fillable = [
        'id',
        'domain_dict_name',
        'lang',
        'description',
    ];

    public function dict()
    {
        return $this->belongsTo(DomainDict::class, 'id');
    }


    public static function getProperties($groupid)
    {
        $id = (new DomainService())->get_id_from_groupid($groupid);
        $lang = (new LocaleService())->getcurlang();

        return self::where('id', $id)
            ->where('lang', $lang)
            ->get();
    }

}
