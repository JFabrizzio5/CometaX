<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Correo genérico del proceso de contratación y del portal. El texto lo arma
 * App\Services\Correos; aquí solo se le da forma.
 *
 * @param  array<int, string>  $lineas  párrafos en Markdown
 * @param  array{0: string, 1: string}|null  $boton  [texto, url]
 * @param  array<int, array{0: string, 1: string, 2?: string}>  $adjuntos  [binario, nombre, mime]
 */
class CorreoCometax extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $asunto,
        public string $titulo,
        public array $lineas,
        public ?array $boton = null,
        private readonly array $adjuntos = [],
        public array $pie = [],
        private readonly ?string $responderA = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->asunto,
            replyTo: [$this->responderA ?? config('cometax.buzon')],
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.cometax');
    }

    public function attachments(): array
    {
        return array_map(
            fn ($a) => Attachment::fromData(fn () => $a[0], $a[1])->withMime($a[2] ?? 'application/pdf'),
            $this->adjuntos,
        );
    }
}
