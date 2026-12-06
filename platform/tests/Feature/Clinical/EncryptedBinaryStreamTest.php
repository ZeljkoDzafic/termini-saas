<?php

declare(strict_types=1);

namespace Tests\Feature\Clinical;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Models\PatientIdentity;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * bytea kolona stize iz PDO-a kao stream; isti model se mora moci dekriptovati vise puta
 * (spec 002: isti pacijent u dva termina u kalendaru dijeli eager-loaded instancu).
 */
final class EncryptedBinaryStreamTest extends TestCase
{
    use DatabaseTransactions;

    public function test_same_bytea_stream_can_be_decrypted_twice(): void
    {
        $created = PatientIdentity::create(['legal_name_enc' => EncryptedBinary::encrypt('Amina Hodzic')]);
        $patient = PatientIdentity::query()->findOrFail($created->id);

        $this->assertSame('Amina Hodzic', EncryptedBinary::decrypt($patient->legal_name_enc));
        $this->assertSame('Amina Hodzic', EncryptedBinary::decrypt($patient->legal_name_enc));
    }
}
