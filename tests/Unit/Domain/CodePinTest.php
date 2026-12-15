<?php

namespace Tests\Unit\Domain;

use App\Domain\Securite\CodePin;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

/** Codes PIN refusés (06-securite.md, 6.1). */
class CodePinTest extends TestCase
{
    public function test_codes_refuses(): void
    {
        $naissance = CarbonImmutable::parse('1985-07-23');
        foreach (['0000', '1111', '1234', '4321', '2345', '9876', '7890', '2307', '0785', '1985', '230785', '123'] as $code) {
            $this->assertNotNull(CodePin::verifier($code, 4, $naissance), "le code {$code} doit être refusé");
        }
    }

    public function test_codes_acceptes(): void
    {
        foreach (['2580', '1397', '8462', '102938'] as $code) {
            $this->assertNull(CodePin::verifier($code, 4, CarbonImmutable::parse('1985-07-23')), "le code {$code} doit être accepté");
        }
    }

    public function test_ancien_code_refuse_et_longueur_gestion(): void
    {
        $this->assertSame("Choisissez un code différent de l'ancien.", CodePin::verifier('2580', 4, null, fn ($p) => $p === '2580'));
        $this->assertNotNull(CodePin::verifier('2580', 6));
        $this->assertNotNull(CodePin::verifier('25a0', 4));
    }
}
