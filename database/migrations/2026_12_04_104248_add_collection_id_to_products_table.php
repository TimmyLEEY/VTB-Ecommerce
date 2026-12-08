<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('collection_id')
                ->nullable()
                ->after('category_id')
                ->constrained('collections')
                ->restrictOnDelete();
        });

        $names = DB::table('products')
            ->whereNotNull('collection')
            ->where('collection', '!=', '')
            ->distinct()
            ->pluck('collection');

        foreach ($names as $originalName) {
            $name = trim($originalName);

            if ($name === '') {
                continue;
            }

            $baseSlug = Str::slug($name);

            if ($baseSlug === '') {
                $baseSlug = 'collection';
            }

            $baseSlug = Str::limit($baseSlug, 220, '');

            $slug = $baseSlug;
            $suffix = 1;

            while (
                DB::table('collections')
                    ->where('slug', $slug)
                    ->exists()
            ) {
                $slug = $baseSlug . '-' . $suffix++;
            }

            $collectionId = DB::table('collections')
                ->insertGetId([
                    'name' => $name,
                    'slug' => $slug,
                    'is_active' => true,
                    'is_featured' => false,
                    'sort_order' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

            DB::table('products')
                ->where('collection', $originalName)
                ->update([
                    'collection_id' => $collectionId,
                ]);
        }
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('collection_id');
        });
    }
};