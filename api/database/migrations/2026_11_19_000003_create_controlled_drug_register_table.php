<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const MESSAGE = 'controlled_drug_register is append-only: rows cannot be changed or deleted';

    public function up(): void
    {
        Schema::create('controlled_drug_register', function (Blueprint $table) {
            $table->id();
            // Restrict: a sale, batch, doctor or user that appears in the register cannot be deleted.
            $table->foreignId('sale_id')->constrained('sales');
            $table->foreignId('sale_item_id')->constrained('sale_items');
            $table->foreignId('medicine_id')->constrained('medicines');
            $table->foreignId('batch_id')->constrained('batches');
            $table->unsignedInteger('quantity');                  // smallest unit, taken from this batch
            $table->string('patient_name');
            $table->string('patient_phone', 20);
            $table->foreignId('customer_id')->nullable()->constrained('customers');
            $table->foreignId('doctor_id')->constrained('doctors');
            // Copies, so the entry stays true if the doctor's details are edited later.
            $table->string('doctor_name');
            $table->string('doctor_registration_no', 50);
            $table->foreignId('pharmacist_id')->constrained('users');
            $table->dateTime('dispensed_at');   // dateTime, not timestamp: MySQL/MariaDB would silently add ON UPDATE CURRENT_TIMESTAMP
            $table->timestamp('created_at')->nullable();           // no updated_at: rows never change

            $table->index('dispensed_at');
            $table->index('patient_phone');
        });

        // The database itself refuses UPDATE and DELETE, even for raw queries.
        $driver = DB::getDriverName();
        $message = self::MESSAGE;

        if ($driver === 'sqlite') {
            foreach (['update' => 'UPDATE', 'delete' => 'DELETE'] as $name => $event) {
                DB::unprepared("CREATE TRIGGER controlled_drug_register_no_{$name} BEFORE {$event} ON controlled_drug_register BEGIN SELECT RAISE(ABORT, '{$message}'); END");
            }
        } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
            foreach (['update' => 'UPDATE', 'delete' => 'DELETE'] as $name => $event) {
                try {
                    DB::unprepared("CREATE TRIGGER controlled_drug_register_no_{$name} BEFORE {$event} ON controlled_drug_register FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$message}'");
                } catch (QueryException $e) {
                    // MySQL 8 with the binary log on (its default) lets a normal account create triggers only with this server setting.
                    if (str_contains($e->getMessage(), '1419')) {
                        Schema::dropIfExists('controlled_drug_register');    // just created and empty: so the migration can simply be run again
                        throw new RuntimeException('MySQL refused to create the register trigger (error 1419). Set log_bin_trust_function_creators=1 in the MySQL server settings (docs/deploy.md, "MySQL 8"), then run the migration again. The controlled drug register must not exist without its triggers.', 0, $e);
                    }
                    throw $e;
                }
            }
        }
    }

    public function down(): void
    {
        // Dropping the table also drops its triggers.
        Schema::dropIfExists('controlled_drug_register');
    }
};
