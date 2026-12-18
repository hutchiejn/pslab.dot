<?php

namespace Tests\Concerns;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

trait UsesMinimalPlanScriptSchema
{
    use UsesMinimalBillingSchema;

    protected function bootMinimalPlanScriptSchema(): void
    {
        $this->bootMinimalBillingSchema();

        Schema::dropIfExists('scripts');

        Schema::create('scripts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('category_id')->nullable();
            $table->unsignedBigInteger('market_id')->nullable();
            $table->string('name');
            $table->string('type')->nullable();
            $table->string('slug')->unique();
            $table->string('short_description')->nullable();
            $table->text('description')->nullable();
            $table->string('instrument')->nullable();
            $table->boolean('is_enabled')->default(true);
            $table->timestamps();
        });
    }
}
