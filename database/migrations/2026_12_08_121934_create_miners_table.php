<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('miners', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('ip_address', 45);
            $table->string('pool_url', 255);
            $table->string('worker', 100);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('miners');
    }
};
