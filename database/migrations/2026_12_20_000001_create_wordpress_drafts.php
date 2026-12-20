<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * New content made into a draft post on a website by the WordPress
 * connector, one row per website: drafted, then published by an editor
 * there. Without a row, the content is still waiting to be drafted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wordpress_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('change_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('post_id');
            $table->string('status', 20)->default('drafted');
            $table->string('by_name', 200)->nullable();
            $table->string('url', 2048)->nullable();
            $table->string('title', 512)->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['change_request_id', 'site_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wordpress_drafts');
    }
};
