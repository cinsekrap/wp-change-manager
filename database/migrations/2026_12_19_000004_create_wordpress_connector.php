<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The WordPress connector: a plugin on each website fetches the approved
 * changes waiting for it, applies them, and says how each went. ACME Change
 * never connects to WordPress, and holds no WordPress passwords.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            // Only a hash of the website's key is kept, like a password.
            $table->char('plugin_key_hash', 64)->nullable()->unique();
            $table->timestamp('plugin_seen_at')->nullable();
        });

        // How each change went on each website it's made on.
        Schema::create('change_request_item_sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('change_request_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            // applied: the plugin made it. by_hand: someone made it themselves
            // and ticked it off. skipped: not made, with a reason.
            $table->string('status', 20);
            $table->text('note')->nullable();
            $table->string('by_name')->nullable();
            $table->timestamps();

            $table->unique(['change_request_item_id', 'site_id'], 'item_site_unique');
        });

        // What each page's fields hold on the live website, as the plugin last
        // sent them. Feeds the request form's current content, later.
        Schema::create('wordpress_page_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->char('path_hash', 64);
            $table->string('path', 1024);
            $table->unsignedBigInteger('post_id');
            $table->string('post_type', 100);
            $table->json('fields');
            $table->timestamp('modified_at')->nullable();
            $table->timestamps();

            $table->unique(['site_id', 'path_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wordpress_page_values');
        Schema::dropIfExists('change_request_item_sites');
        Schema::table('sites', function (Blueprint $table) {
            $table->dropUnique(['plugin_key_hash']);
            $table->dropColumn(['plugin_key_hash', 'plugin_seen_at']);
        });
    }
};
