<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Create tags table
        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type'); // 'color', 'shape', etc.
            $table->timestamps();
        });

        // 2. Create taggables table
        Schema::create('taggables', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tag_id');
            $table->unsignedBigInteger('taggable_id');
            $table->string('taggable_type');
            $table->timestamps();

            $table->foreign('tag_id')
                  ->references('id')
                  ->on('tags')
                  ->onDelete('cascade');

            $table->index(['taggable_type', 'taggable_id']);
            $table->unique(['tag_id', 'taggable_id', 'taggable_type']);
        });

        // 3. Migrate existing colors
        $colorIdMap = [];
        if (Schema::hasTable('catalogue_colors')) {
            $colors = DB::table('catalogue_colors')->get();
            foreach ($colors as $color) {
                $newId = DB::table('tags')->insertGetId([
                    'name' => $color->name,
                    'type' => 'color',
                    'created_at' => $color->created_at ?? now(),
                    'updated_at' => $color->updated_at ?? now(),
                ]);
                $colorIdMap[$color->id] = $newId;
            }
        }

        // 4. Migrate existing shapes
        $shapeIdMap = [];
        if (Schema::hasTable('catalogue_shapes')) {
            $shapes = DB::table('catalogue_shapes')->get();
            foreach ($shapes as $shape) {
                $newId = DB::table('tags')->insertGetId([
                    'name' => $shape->name,
                    'type' => 'shape',
                    'created_at' => $shape->created_at ?? now(),
                    'updated_at' => $shape->updated_at ?? now(),
                ]);
                $shapeIdMap[$shape->id] = $newId;
            }
        }

        // 5. Migrate existing product attribute links
        if (Schema::hasTable('catalogue_product_attributes')) {
            $attributes = DB::table('catalogue_product_attributes')->get();
            foreach ($attributes as $attr) {
                $newTagId = null;
                if ($attr->attributable_type === 'App\Models\CatalogueColor') {
                    $newTagId = $colorIdMap[$attr->attributable_id] ?? null;
                } elseif ($attr->attributable_type === 'App\Models\CatalogueShape') {
                    $newTagId = $shapeIdMap[$attr->attributable_id] ?? null;
                }

                if ($newTagId) {
                    $exists = DB::table('taggables')
                        ->where('tag_id', $newTagId)
                        ->where('taggable_id', $attr->article_id)
                        ->where('taggable_type', 'App\Models\CatalogProductArticle')
                        ->exists();

                    if (!$exists) {
                        DB::table('taggables')->insert([
                            'tag_id' => $newTagId,
                            'taggable_id' => $attr->article_id,
                            'taggable_type' => 'App\Models\CatalogProductArticle',
                            'created_at' => $attr->created_at ?? now(),
                            'updated_at' => $attr->updated_at ?? now(),
                        ]);
                    }
                }
            }
        }

        // 6. Drop legacy tables
        Schema::dropIfExists('catalogue_product_attributes');
        Schema::dropIfExists('catalogue_colors');
        Schema::dropIfExists('catalogue_shapes');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Recreate legacy tables
        Schema::create('catalogue_colors', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('hex_code')->nullable();
            $table->timestamps();
        });

        Schema::create('catalogue_shapes', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('catalogue_product_attributes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('article_id');
            $table->unsignedBigInteger('attributable_id');
            $table->string('attributable_type');
            $table->timestamps();
        });

        // Migrate back colors
        $colors = DB::table('tags')->where('type', 'color')->get();
        foreach ($colors as $c) {
            DB::table('catalogue_colors')->insert([
                'id' => $c->id,
                'name' => $c->name,
                'hex_code' => null,
                'created_at' => $c->created_at,
                'updated_at' => $c->updated_at,
            ]);
        }

        // Migrate back shapes
        $shapes = DB::table('tags')->where('type', 'shape')->get();
        foreach ($shapes as $s) {
            DB::table('catalogue_shapes')->insert([
                'id' => $s->id,
                'name' => $s->name,
                'created_at' => $s->created_at,
                'updated_at' => $s->updated_at,
            ]);
        }

        // Migrate back attributes
        $taggables = DB::table('taggables')->get();
        foreach ($taggables as $t) {
            $tag = DB::table('tags')->where('id', $t->tag_id)->first();
            if ($tag) {
                $type = $tag->type === 'color' ? 'App\Models\CatalogueColor' : 'App\Models\CatalogueShape';
                DB::table('catalogue_product_attributes')->insert([
                    'article_id' => $t->taggable_id,
                    'attributable_id' => $t->tag_id,
                    'attributable_type' => $type,
                    'created_at' => $t->created_at,
                    'updated_at' => $t->updated_at,
                ]);
            }
        }

        Schema::dropIfExists('taggables');
        Schema::dropIfExists('tags');
    }
};
