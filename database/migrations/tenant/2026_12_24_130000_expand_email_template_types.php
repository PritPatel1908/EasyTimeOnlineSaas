<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlsrv') {
            return;
        }

        $constraints = DB::select("
            SELECT cc.name
            FROM sys.check_constraints cc
            INNER JOIN sys.tables t ON t.object_id = cc.parent_object_id
            INNER JOIN sys.columns c ON c.object_id = t.object_id
                AND c.name = 'template_type'
            WHERE t.name = 'email_templates'
              AND cc.parent_column_id = c.column_id
        ");

        foreach ($constraints as $constraint) {
            $name = str_replace(']', ']]', $constraint->name);
            DB::statement("ALTER TABLE [dbo].[email_templates] DROP CONSTRAINT [$name]");
        }

        DB::statement('ALTER TABLE [dbo].[email_templates] ALTER COLUMN [template_type] NVARCHAR(191) NOT NULL');
    }

    public function down(): void
    {
        // The repair removes the SQL Server enum-style check constraint.
        // The application model now owns the allowed template types.
    }
};
