<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('sales_orders', 'revision_no')) {
                $table->unsignedInteger('revision_no')->default(0)->after('status');
            }
            if (! Schema::hasColumn('sales_orders', 'revision_reason')) {
                $table->text('revision_reason')->nullable()->after('revision_no');
            }
            if (! Schema::hasColumn('sales_orders', 'revision_requested_by')) {
                $table->unsignedBigInteger('revision_requested_by')->nullable()->after('revision_reason');
            }
            if (! Schema::hasColumn('sales_orders', 'revision_approved_by')) {
                $table->unsignedBigInteger('revision_approved_by')->nullable()->after('revision_requested_by');
            }
            if (! Schema::hasColumn('sales_orders', 'revision_approved_at')) {
                $table->timestamp('revision_approved_at')->nullable()->after('revision_approved_by');
            }
        });

        if (! Schema::hasTable('sales_order_revisions')) {
            Schema::create('sales_order_revisions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('sales_order_id')->constrained('sales_orders')->cascadeOnDelete();
                $table->unsignedInteger('revision_no')->default(1);
                $table->string('action', 40); // REQUESTED, SUBMITTED, APPROVED, REJECTED
                $table->text('notes')->nullable();
                $table->unsignedBigInteger('actor_employee_id')->nullable();
                $table->json('snapshot_json')->nullable();
                $table->timestamps();

                $table->index(['sales_order_id', 'revision_no']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_order_revisions');
    }
};