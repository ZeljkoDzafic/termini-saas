<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// db/schema.sql sekcija 02 "Identitet i tenancy". T005 (Filament Platform panel): platforma
// treba nacin da razlikuje platform admina (upravlja organizacijama/licencama/moderacijom, van
// bilo koje jedne ordinacije) od osoblja ordinacije (organization_memberships). Namjerno boolean
// na users, ne posebna tabela/rola sistem — platform admin nije tenant-scoped koncept i ovaj
// projekat nema (jos) potrebu za vise nivoa platform ovlasti.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('is_platform_admin')->default(false)->after('mfa_required');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('is_platform_admin');
        });
    }
};
