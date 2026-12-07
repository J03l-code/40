<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('is_superadmin')->default(false)->after('password');
            $table->boolean('is_suspended')->default(false)->after('is_superadmin');
            $table->string('suspended_reason')->nullable()->after('is_suspended');
            $table->timestamp('suspended_at')->nullable()->after('suspended_reason');
            $table->timestamp('accepted_terms_at')->nullable()->after('suspended_at');
            $table->timestamp('last_login_at')->nullable()->after('accepted_terms_at');
            $table->softDeletes();
        });

        Schema::create('user_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('theme', 16)->default('system');
            $table->string('timezone', 64)->default('America/Guayaquil');
            $table->boolean('sound_enabled')->default(false);
            $table->boolean('reduced_motion')->default(false);
            $table->string('locale', 12)->default('es');
            $table->json('preferences')->nullable();
            $table->timestamps();
        });

        Schema::create('app_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 100)->unique();
            $table->longText('value')->nullable();
            $table->string('type', 24)->default('string');
            $table->string('group', 40)->default('general');
            $table->string('description')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_settings');
        Schema::dropIfExists('user_settings');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropSoftDeletes();
            $table->dropColumn([
                'is_superadmin',
                'is_suspended',
                'suspended_reason',
                'suspended_at',
                'accepted_terms_at',
                'last_login_at',
            ]);
        });
    }
};
