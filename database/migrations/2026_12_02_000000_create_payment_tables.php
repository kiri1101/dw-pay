<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->decimal('balance', 19, 4);
            $table->rememberToken();
            $table->timestampsTz();
        });
        DB::statement('ALTER TABLE users ADD CONSTRAINT users_balance_not_negative CHECK (balance >= 0)');

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->string('reference')->unique();
            $table->uuid('idempotency_key');
            $table->decimal('amount', 19, 4);
            $table->string('description', 140)->nullable();
            $table->string('status');
            $table->string('failure_code')->nullable();
            $table->timestampTz('processed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['user_id', 'idempotency_key']);
            $table->index(['user_id', 'id']);
        });
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_amount_positive CHECK (amount > 0)');
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_status_known CHECK (status IN ('PENDING', 'COMPLETED', 'FAILED'))");

        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('payment_id')->nullable()->unique()->constrained();
            $table->string('type');
            $table->decimal('amount', 19, 4);
            $table->decimal('balance_before', 19, 4);
            $table->decimal('balance_after', 19, 4);
            $table->timestampTz('created_at');
        });
        DB::statement("ALTER TABLE ledger_entries ADD CONSTRAINT ledger_entries_type_known CHECK (type IN ('OPENING', 'DEBIT'))");
        DB::statement('REVOKE UPDATE, DELETE, TRUNCATE ON ledger_entries FROM app_user');
    }

    public function down(): void
    {
        Schema::dropIfExists('ledger_entries');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('users');
    }
};
