<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// db/schema.sql sekcija 01 "Ekstenzije i tipovi". Vjeran prenos: PostgreSQL ekstenzije i
// custom ENUM tipove Laravel Schema Builder ne pokriva, pa se koristi cist DB::statement().
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS pgcrypto');
        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');
        DB::statement('CREATE EXTENSION IF NOT EXISTS citext');
        DB::statement('CREATE EXTENSION IF NOT EXISTS cube');
        DB::statement('CREATE EXTENSION IF NOT EXISTS earthdistance');

        DB::statement("
            CREATE TYPE appointment_status AS ENUM
              ('requested','held','confirmed','checked_in','in_progress','completed','cancelled','no_show')
        ");
        DB::statement("CREATE TYPE consent_status AS ENUM ('active','revoked','expired')");
        DB::statement("
            CREATE TYPE clinical_record_status AS ENUM
              ('draft','signed','corrected','entered_in_error')
        ");
    }

    public function down(): void
    {
        DB::statement('DROP TYPE IF EXISTS clinical_record_status');
        DB::statement('DROP TYPE IF EXISTS consent_status');
        DB::statement('DROP TYPE IF EXISTS appointment_status');

        DB::statement('DROP EXTENSION IF EXISTS earthdistance');
        DB::statement('DROP EXTENSION IF EXISTS cube');
        DB::statement('DROP EXTENSION IF EXISTS citext');
        DB::statement('DROP EXTENSION IF EXISTS btree_gist');
        DB::statement('DROP EXTENSION IF EXISTS pgcrypto');
    }
};
