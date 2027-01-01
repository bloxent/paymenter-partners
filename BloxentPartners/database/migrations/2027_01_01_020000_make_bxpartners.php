<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ext_bxpartners_shops', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->string('name', 60);
            $table->string('host', 190)->nullable()->unique();
            $table->string('state', 10)->default('asked');
            $table->string('about', 1000)->nullable();
            $table->string('mail', 190)->nullable();
            $table->decimal('uplift', 6, 2)->default(0);
            $table->decimal('most', 6, 2)->nullable();
            $table->decimal('share', 5, 2)->default(0);
            $table->json('only')->nullable();
            $table->json('sells')->nullable();
            $table->json('look')->nullable();
            $table->string('logo', 190)->nullable();
            $table->string('icon', 190)->nullable();
            $table->boolean('is_https')->default(true);
            $table->dateTime('checked_at')->nullable();
            $table->dateTime('failed_at')->nullable();
            $table->timestamps();
            $table->index('state');
        });
        Schema::create('ext_bxpartners_people', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shop_id')->constrained('ext_bxpartners_shops')->cascadeOnDelete();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->timestamps();
        });
        Schema::create('ext_bxpartners_sold', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shop_id')->constrained('ext_bxpartners_shops')->cascadeOnDelete();
            $table->foreignId('service_id')->unique()->constrained('services')->cascadeOnDelete();
            $table->decimal('uplift', 6, 2);
            $table->decimal('share', 5, 2);
            $table->timestamps();
        });
        Schema::create('ext_bxpartners_payouts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shop_id')->constrained('ext_bxpartners_shops')->restrictOnDelete();
            $table->string('currency_code', 3);
            $table->decimal('amount', 17, 2);
            $table->text('way')->nullable();
            $table->string('state', 10)->default('asked');
            $table->string('note', 500)->nullable();
            $table->dateTime('done_at')->nullable();
            $table->timestamps();
        });
        Schema::create('ext_bxpartners_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shop_id')->constrained('ext_bxpartners_shops')->restrictOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->foreignId('service_id')->nullable()->constrained('services')->nullOnDelete();
            $table->string('kind', 10);
            $table->string('currency_code', 3);
            $table->decimal('amount', 17, 2);
            $table->string('once', 60)->nullable()->unique();
            $table->string('note', 200)->nullable();
            $table->dateTime('due_at');
            $table->timestamps();
            $table->index(['shop_id', 'currency_code', 'due_at']);
        });
    }

    public function down(): void
    {
        foreach (['entries', 'payouts', 'sold', 'people', 'shops'] as $one) {
            Schema::dropIfExists("ext_bxpartners_$one");
        }
    }
};
