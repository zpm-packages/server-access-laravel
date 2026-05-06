<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ssh_servers')) {
            Schema::create('ssh_servers', function (Blueprint $table) {
                $table->ulid('id')->primary();
                $table->string('name');
                $table->string('host')->nullable();
                $table->unsignedInteger('port')->default(22);
                $table->string('operating_system');
                $table->string('manager_username')->nullable();
                $table->boolean('is_current_system')->default(false);
                $table->timestamps();
            });
        }

        if (Schema::hasTable('ssh_users') && ! Schema::hasColumn('ssh_users', 'ssh_server_id')) {
            Schema::table('ssh_users', function (Blueprint $table) {
                $table->foreignUlid('ssh_server_id')->nullable()->after('id')->constrained('ssh_servers')->cascadeOnDelete();
            });
        }

        if (Schema::hasTable('ssh_users')) {
            Schema::table('ssh_users', function (Blueprint $table) {
                if (Schema::hasColumn('ssh_users', 'username')) {
                    try {
                        $table->dropUnique('ssh_users_username_unique');
                    } catch (Throwable $exception) {
                    }

                    try {
                        $table->unique(['ssh_server_id', 'username']);
                    } catch (Throwable $exception) {
                    }
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ssh_users') && Schema::hasColumn('ssh_users', 'ssh_server_id')) {
            Schema::table('ssh_users', function (Blueprint $table) {
                try {
                    $table->dropUnique(['ssh_server_id', 'username']);
                } catch (Throwable $exception) {
                }

                $table->dropConstrainedForeignId('ssh_server_id');
                $table->unique('username');
            });
        }

        Schema::dropIfExists('ssh_servers');
    }
};