<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

use App\\Services\\ConstantService;
use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('domain_dicts', function (Blueprint $table): void {
            $table->string('title', 200)->nullable();
            $table->unsignedInteger('lang')->nullable();
            $table->text('description')->nullable();
        });

        Schema::create('domain_title_registry', function (Blueprint $table): void {
            $table->unsignedBigInteger('domain_id');
            $table->unsignedInteger('lang');
            $table->string('title', 200);
            $table->string('normalized_title', 200);
            $table->primary(['domain_id', 'lang']);
            $table->unique(['lang', 'normalized_title'], 'domain_title_language_unique');
        });

        $locale = (string) config('app.locale', 'en');
        $defaultLang = ConstantService::LANGUAGE_CONFIG[$locale]['id'] ?? null;

        foreach (DB::table('domain_dicts')->orderBy('id')->get() as $dict) {
            $entries = DB::table('domain_trees')
                ->where('id', $dict->id)
                ->orderBy('lang')
                ->get();

            $usable = $entries->filter(
                static fn ($entry): bool => trim((string) $entry->domain_dict_name) !== ''
            );

            $original = $defaultLang === null
                ? null
                : $usable->firstWhere('lang', $defaultLang);

            $original ??= $usable->first();

            if ($original === null) {
                throw new RuntimeException(
                    "Cannot migrate domain_dicts.id={$dict->id}: no non-empty localized title exists. Add a title before retrying."
                );
            }

            $title = trim((string) $original->domain_dict_name);
            $normalized = mb_strtolower($title, 'UTF-8');

            DB::table('domain_dicts')->where('id', $dict->id)->update([
                'title' => $title,
                'lang' => (int) $original->lang,
                'description' => $original->description,
            ]);

            DB::table('domain_title_registry')->insert([
                'domain_id' => (int) $dict->id,
                'lang' => (int) $original->lang,
                'title' => $title,
                'normalized_title' => $normalized,
            ]);

            // The original title now lives only in domain_dicts. Keep all other
            // localized rows as optional translations.
            DB::table('domain_trees')
                ->where('id', $dict->id)
                ->where('lang', $original->lang)
                ->delete();

            foreach ($usable->reject(
                static fn ($entry): bool => (int) $entry->lang === (int) $original->lang
            ) as $translation) {
                DB::table('domain_title_registry')->insert([
                    'domain_id' => (int) $dict->id,
                    'lang' => (int) $translation->lang,
                    'title' => trim((string) $translation->domain_dict_name),
                    'normalized_title' => mb_strtolower(trim((string) $translation->domain_dict_name), 'UTF-8'),
                ]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('domain_title_registry') && Schema::hasTable('domain_dicts')) {
            foreach (DB::table('domain_dicts')->whereNotNull('title')->orderBy('id')->get() as $dict) {
                $exists = DB::table('domain_trees')
                    ->where('id', $dict->id)
                    ->where('lang', $dict->lang)
                    ->exists();

                if (!$exists) {
                    DB::table('domain_trees')->insert([
                        'id' => $dict->id,
                        'domain_dict_name' => $dict->title,
                        'lang' => $dict->lang,
                        'description' => $dict->description,
                    ]);
                }
            }
        }

        Schema::dropIfExists('domain_title_registry');

        Schema::table('domain_dicts', function (Blueprint $table): void {
            $table->dropColumn(['title', 'lang', 'description']);
        });
    }
};
