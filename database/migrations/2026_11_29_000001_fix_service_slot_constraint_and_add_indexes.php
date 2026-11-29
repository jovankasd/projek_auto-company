<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->dropUnique('uq_services_slot');
            $table->index(['service_date', 'slot_hour', 'vehicle_plate_number'], 'idx_services_slot_lookup');
            $table->index(['status', 'completed_at'], 'idx_services_status_completed');
            $table->index('created_at', 'idx_services_created_at');
        });

        Schema::table('service_items', function (Blueprint $table) {
            $table->index(['service_id', 'item_type'], 'idx_service_items_service_type');
        });

        Schema::table('test_drives', function (Blueprint $table) {
            $table->index('preferred_date', 'idx_test_drives_preferred_date');
        });

        Schema::table('spare_parts', function (Blueprint $table) {
            $table->index(['is_available', 'sort_order'], 'idx_spare_parts_avail_sort');
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->index('created_at', 'idx_audit_logs_created_at');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->index('phone_number', 'idx_users_phone_number');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('idx_users_phone_number');
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex('idx_audit_logs_created_at');
        });

        Schema::table('spare_parts', function (Blueprint $table) {
            $table->dropIndex('idx_spare_parts_avail_sort');
        });

        Schema::table('test_drives', function (Blueprint $table) {
            $table->dropIndex('idx_test_drives_preferred_date');
        });

        Schema::table('service_items', function (Blueprint $table) {
            $table->dropIndex('idx_service_items_service_type');
        });

        Schema::table('services', function (Blueprint $table) {
            $table->dropIndex('idx_services_created_at');
            $table->dropIndex('idx_services_status_completed');
            $table->dropIndex('idx_services_slot_lookup');
            $table->unique(['service_date', 'slot_hour', 'vehicle_plate_number'], 'uq_services_slot');
        });
    }
};
