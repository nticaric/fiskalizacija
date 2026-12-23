<?php

use Nticaric\Fiskalizacija\Generators\RacunNapojnicaType;
use Nticaric\Fiskalizacija\Generators\RacunType;
use PHPUnit\Framework\TestCase;

class ZastitniKodTest extends TestCase
{
    private static $key;

    public static function setUpBeforeClass(): void
    {
        // PHP on Windows often finds no OpenSSL configuration file and then generates no key; an empty file is enough
        $config = tempnam(sys_get_temp_dir(), 'zki');

        self::$key = openssl_pkey_new([
            'config'           => $config,
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA
        ]);

        unlink($config);

        self::assertNotFalse(self::$key, 'The throwaway RSA key could not be generated');
    }

    public static function billProvider(): array
    {
        return [
            'RacunType'          => [new RacunType()],
            'RacunNapojnicaType' => [new RacunNapojnicaType()]
        ];
    }

    /**
     * @dataProvider billProvider
     */
    public function testBillIssuedBefore2027IsSignedWithSha1($bill)
    {
        $zastKod = $this->generate($bill, '31.12.2026 23:59:59');

        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $zastKod);
        $this->assertSame($this->expected('31.12.2026 23:59:59', OPENSSL_ALGO_SHA1), $zastKod);
        $this->assertNotSame($this->expected('31.12.2026 23:59:59', OPENSSL_ALGO_SHA256), $zastKod);
    }

    /**
     * @dataProvider billProvider
     */
    public function testBillIssuedFrom2027IsSignedWithSha256($bill)
    {
        $zastKod = $this->generate($bill, '01.01.2027 00:00:00');

        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $zastKod);
        $this->assertSame($this->expected('01.01.2027 00:00:00', OPENSSL_ALGO_SHA256), $zastKod);
        $this->assertNotSame($this->expected('01.01.2027 00:00:00', OPENSSL_ALGO_SHA1), $zastKod);
    }

    /**
     * @dataProvider billProvider
     */
    public function testDateTimeInTheXmlFormatIsRecognized($bill)
    {
        $this->assertSame(
            $this->expected('31.12.2026T23:59:59', OPENSSL_ALGO_SHA1),
            $this->generate($bill, '31.12.2026T23:59:59')
        );
        $this->assertSame(
            $this->expected('01.01.2027T00:00:00', OPENSSL_ALGO_SHA256),
            $this->generate($bill, '01.01.2027T00:00:00')
        );
    }

    /**
     * @dataProvider billProvider
     */
    public function testMissingOrUnknownDateFormatIsStillSignedWithSha1($bill)
    {
        foreach ([null, '', '2027-01-01 00:00:00'] as $dateTime) {
            $this->assertSame(
                $this->expected($dateTime, OPENSSL_ALGO_SHA1),
                $this->generate($bill, $dateTime),
                'Date of issue: ' . var_export($dateTime, true)
            );
        }
    }

    private function generate($bill, $dateTime)
    {
        return $bill->generirajZastKod(self::$key, "32314900695", $dateTime, 1, "ODV1", "1", "456.10");
    }

    private function expected($dateTime, $algorithm)
    {
        $signed = openssl_sign("32314900695" . $dateTime . "1" . "ODV1" . "1" . "456.10", $signature, self::$key, $algorithm);

        $this->assertTrue($signed);

        return md5($signature);
    }
}
