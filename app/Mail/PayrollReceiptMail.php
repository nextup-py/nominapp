<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Correo con el recibo de salario de un empleado adjunto en PDF. */
class PayrollReceiptMail extends Mailable
{
    /**
     * @param  string  $subjectLine  Asunto ya con las variables reemplazadas.
     * @param  string  $bodyText  Cuerpo en texto plano.
     * @param  string  $pdf  Contenido binario del PDF.
     * @param  string  $fileName  Nombre del archivo adjunto.
     * @param  string|null  $bccAddress  Copia oculta opcional.
     */
    public function __construct(
        public string $subjectLine,
        public string $bodyText,
        public string $pdf,
        public string $fileName,
        public ?string $bccAddress = null,
    ) {}

    /** Asunto y copia oculta. */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->subjectLine,
            bcc: filled($this->bccAddress) ? [new Address($this->bccAddress)] : [],
        );
    }

    /** Cuerpo: el texto del ajuste con los saltos de línea conservados. */
    public function content(): Content
    {
        return new Content(htmlString: nl2br(e($this->bodyText)));
    }

    /**
     * El recibo en PDF.
     *
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [Attachment::fromData(fn () => $this->pdf, $this->fileName)->withMime('application/pdf')];
    }
}
