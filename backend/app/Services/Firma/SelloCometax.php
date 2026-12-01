<?php

namespace App\Services\Firma;

use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Certificado X.509 propio con el que CometaX sella digitalmente cada PDF
 * (firma PKCS#7 incrustada, la que Adobe Reader muestra en el panel de firmas).
 *
 * No es la e.firma del SAT ni una firma avanzada: es un sello de integridad.
 * Su valor es técnico: si alguien cambia una sola hoja del PDF, el lector
 * marca que el documento se modificó después de firmarse.
 */
class SelloCometax
{
    public function disponible(): bool
    {
        $d = Storage::disk('local');

        return $d->exists(config('cometax.firma.certificado')) && $d->exists(config('cometax.firma.llave'));
    }

    /** @return array{cert: string, key: string, password: string} */
    public function credenciales(): array
    {
        if (! $this->disponible()) {
            throw new RuntimeException('Falta el certificado de sello. Corre: php artisan cometax:certificado');
        }

        return [
            'cert' => Storage::disk('local')->get(config('cometax.firma.certificado')),
            'key' => Storage::disk('local')->get(config('cometax.firma.llave')),
            'password' => (string) config('cometax.firma.llave_password'),
        ];
    }

    /** Huella SHA-256 del certificado, para mostrarla en la constancia y en /verificar. */
    public function huella(): ?string
    {
        if (! $this->disponible()) {
            return null;
        }
        $pem = Storage::disk('local')->get(config('cometax.firma.certificado'));
        $der = base64_decode(preg_replace('/-----[^-]+-----|\s+/', '', $pem));

        return strtoupper(implode(':', str_split(hash('sha256', $der), 2)));
    }

    public function generar(string $password = '', int $anios = 10): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $dn = [
            'countryName' => 'MX',
            'stateOrProvinceName' => 'Ciudad de Mexico',
            'organizationName' => 'CometaX',
            'commonName' => 'CometaX - Sello de documentos',
            'emailAddress' => config('cometax.buzon'),
        ];
        $csr = openssl_csr_new($dn, $key, ['digest_alg' => 'sha256']);
        $cert = openssl_csr_sign($csr, null, $key, 365 * $anios, ['digest_alg' => 'sha256'], random_int(1, PHP_INT_MAX));

        openssl_x509_export($cert, $certPem);
        openssl_pkey_export($key, $keyPem, $password !== '' ? $password : null);

        Storage::disk('local')->put(config('cometax.firma.certificado'), $certPem);
        Storage::disk('local')->put(config('cometax.firma.llave'), $keyPem);
    }
}
