<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dontstarve_jobs', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('server_id')->index();
            $table->unsignedInteger('user_id')->nullable();
            $table->string('kind', 16);
            $table->string('status', 12)->index();
            $table->string('step', 12);
            $table->string('note', 32)->nullable();
            $table->unsignedInteger('tick')->default(0);
            $table->longText('data');
            $table->timestamps();
        });
        Schema::create('dontstarve_plans', function (Blueprint $table): void {
            $table->unsignedInteger('server_id')->primary();
            $table->unsignedInteger('user_id')->nullable();
            $table->text('restart')->nullable();
            $table->unsignedBigInteger('next_at')->nullable()->index();
            $table->string('note', 32)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['dontstarve_plans', 'dontstarve_jobs'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
