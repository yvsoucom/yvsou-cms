<?php
/**
* SPDX-FileCopyrightText: (c) 2025  Hangzhou Domain Zones Technology Co., Ltd.
* SPDX-FileContributor: Lican Huang
* @created 2025-08-03
*
* SPDX-License-Identifier: GPL-3.0-or-later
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

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class HttpApiService
{
    /**
     * Call an explicitly allowlisted HTTPS endpoint.
     */
    public function callRemote(string $url, array $query = []): array
    {
        $parts = parse_url($url);
        $host = is_array($parts) ? strtolower((string) ($parts['host'] ?? '')) : '';
        $allowedHosts = config('services.remote_api.allowed_hosts', config('remote_api.allowed_hosts', []));

        if (
            !is_array($parts)
            || ($parts['scheme'] ?? null) !== 'https'
            || $host === ''
            || isset($parts['user'])
            || isset($parts['pass'])
            || (isset($parts['port']) && $parts['port'] !== 443)
            || !is_array($allowedHosts)
            || !in_array($host, $allowedHosts, true)
        ) {
            return [
                'error' => true,
                'message' => 'Remote API host is not permitted.',
            ];
        }

        try {
            $response = Http::timeout(10)
                ->withOptions(['allow_redirects' => false])
                ->get($url, $query);

            if ($response->successful()) {
                $data = $response->json();

                return is_array($data)
                    ? $data
                    : ['data' => $data];
            }

            Log::warning('Allowlisted remote API request failed.', [
                'host' => $host,
                'status' => $response->status(),
            ]);

            return [
                'error' => true,
                'message' => 'Remote API request failed.',
                'status' => $response->status(),
            ];
        } catch (\Throwable $exception) {
            Log::error('Allowlisted remote API request threw an exception.', [
                'host' => $host,
                'exception_class' => get_class($exception),
            ]);

            return [
                'error' => true,
                'message' => 'Remote API request failed.',
            ];
        }
    }
}
