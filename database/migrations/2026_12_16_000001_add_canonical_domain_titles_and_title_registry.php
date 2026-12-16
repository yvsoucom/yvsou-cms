<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

use App\Services\ConstantService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

return new class extends Migration {
    public function up(): void
    {
        $orphanedTranslation = DB::table('domain_trees as translations')
            ->leftJoin('domain_dicts as dictionaries', 'dictionaries.id', '=', 'translations.id')
            ->whereNull('dictionaries.id')
            ->exists();

        if ($orphanedTranslation) {
            throw new RuntimeException(
                'Cannot migrate domain titles: domain_trees contains rows without a matching domain_dicts identity. Repair these orphaned rows before retrying.'
            );
        }

        $locale = (string) config('app.locale', 'en');
        $defaultLang = ConstantService::LANGUAGE_CONFIG[$locale]['id'] ?? null;
        $backfill = [];
        $seenTitles = [];

        // Validate the complete legacy data set before changing any schema or
        // rows. This avoids a half-migrated installation when a title is missing
        // or already duplicated across original/translated language entries.
        foreach (DB::table('domain_dicts')->orderBy('id')->get() as $dict) {
            $entries = DB::table('domain_trees')
                ->where('id', $dict->id)
                ->orderBy('lang')
                ->get();

            $descriptionWithoutTitle = $entries->first(
                static fn ($entry): bool => trim((string) $entry->domain_dict_name) === ''
                    && trim((string) $entry->description) !== ''
            );
            if ($descriptionWithoutTitle !== null) {
                throw new RuntimeException(
                    "Cannot migrate domain_dicts.id={$dict->id}: language {$descriptionWithoutTitle->lang} has a description but no title. Add a title or clear that description before retrying."
                );
            }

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

            $backfill[(int) $dict->id] = [
                'original' => $original,
                'translations' => $usable->reject(
                    static fn ($entry): bool => (int) $entry->lang === (int) $original->lang
                )->values(),
            ];

            foreach ($usable as $entry) {
                $normalized = mb_strtolower(trim((string) $entry->domain_dict_name), 'UTF-8');
                $key = (int) $entry->lang . ':' . $normalized;
                if (isset($seenTitles[$key]) && $seenTitles[$key] !== (int) $dict->id) {
                    throw new RuntimeException(
                        "Cannot migrate duplicate domain title '{$entry->domain_dict_name}' in language {$entry->lang}; it is used by domain IDs {$seenTitles[$key]} and {$dict->id}."
                    );
                }
                $seenTitles[$key] = (int) $dict->id;
            }
        }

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

        foreach ($backfill as $domainId => $data) {
            $original = $data['original'];
            $title = trim((string) $original->domain_dict_name);

            DB::table('domain_dicts')->where('id', $domainId)->update([
                'title' => $title,
                'lang' => (int) $original->lang,
                'description' => $original->description,
            ]);

            DB::table('domain_title_registry')->insert([
                'domain_id' => $domainId,
                'lang' => (int) $original->lang,
                'title' => $title,
                'normalized_title' => mb_strtolower($title, 'UTF-8'),
            ]);

            // The original title now lives only in domain_dicts. Translation
            // rows remain optional and are retained exactly as supplied.
            DB::table('domain_trees')
                ->where('id', $domainId)
                ->where('lang', $original->lang)
                ->delete();

            // Empty-title rows do not represent translations. Rows carrying a
            // description without a title were rejected during preflight above.
            DB::table('domain_trees')
                ->where('id', $domainId)
                ->whereRaw("TRIM(domain_dict_name) = ''")
                ->delete();

            foreach ($data['translations'] as $translation) {
                $translationTitle = trim((string) $translation->domain_dict_name);
                DB::table('domain_title_registry')->insert([
                    'domain_id' => $domainId,
                    'lang' => (int) $translation->lang,
                    'title' => $translationTitle,
                    'normalized_title' => mb_strtolower($translationTitle, 'UTF-8'),
                ]);
            }
        }

        Schema::table('domain_dicts', function (Blueprint $table): void {
            $table->string('title', 200)->nullable(false)->change();
            $table->unsignedInteger('lang')->nullable(false)->change();
        });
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
