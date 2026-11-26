<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('news_article_embeddings', function (Blueprint $table) {
            $table->foreignId('news_article_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('model');
            $table->binary('vector');
            $table->timestamps();
        });

        // user_id is the Jepflow SSO id (no users table). The vote keeps its
        // own copy of the vector because articles are pruned after 30 days.
        Schema::create('news_article_votes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->foreignId('news_article_id')->nullable()->constrained()->nullOnDelete();
            $table->tinyInteger('direction');
            $table->string('model')->nullable();
            $table->binary('vector')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'news_article_id']);
            $table->index('user_id');
        });

        Schema::create('user_interest_profiles', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->primary();
            $table->string('model');
            $table->binary('positive')->nullable();
            $table->binary('negative')->nullable();
            $table->unsignedInteger('positive_count')->default(0);
            $table->unsignedInteger('negative_count')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_interest_profiles');
        Schema::dropIfExists('news_article_votes');
        Schema::dropIfExists('news_article_embeddings');
    }
};
