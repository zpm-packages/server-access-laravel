<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ssh_users')) {
            Schema::create('ssh_users', function (Blueprint $table) {
                $table->ulid('id')->primary();
                $table->string('manager_entry_id')->nullable()->unique();
                $table->string('username')->unique();
                $table->string('name')->nullable();
                $table->string('home_directory')->nullable();
                $table->text('comment')->nullable();
                $table->json('groups')->nullable();
                $table->string('owner_id')->nullable()->index();
                $table->boolean('is_root')->default(false);
                $table->boolean('can_read_entries')->default(true);
                $table->boolean('can_write_entries')->default(false);
                $table->boolean('can_manage_entries')->default(false);
                $table->json('managed_directories')->nullable();
                $table->json('permissions')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ssh_keys')) {
            Schema::create('ssh_keys', function (Blueprint $table) {
                $table->ulid('id')->primary();
                $table->foreignUlid('ssh_user_id')->constrained('ssh_users')->cascadeOnDelete();
                $table->string('name')->nullable();
                $table->string('public_key_path')->nullable();
                $table->string('private_key_path')->nullable();
                $table->text('public_key')->nullable();
                $table->text('comment')->nullable();
                $table->string('key_type')->nullable();
                $table->unsignedInteger('key_bits')->nullable();
                $table->boolean('is_managed')->default(false);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ssh_keys');
        Schema::dropIfExists('ssh_users');
    }
};