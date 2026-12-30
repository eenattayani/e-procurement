<?php

namespace App\Support\Templates;

use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Dikirim lewat antrean setelah transaksi selesai. Isi job dienkripsi karena dapat memuat tautan rahasia. */
class TemplatedNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    /** @param array<string, string> $data */
    public function __construct(
        public readonly TemplateCode $code,
        public readonly array $data = [],
        public readonly ?string $actionUrl = null,
        public readonly ?string $actionLabel = null,
    ) {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return $this->code->storesInDatabase() ? ['mail', 'database'] : ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $content = $this->render($notifiable);

        return (new MailMessage)
            ->subject($content['subject'])
            ->view('mail.templated', [
                ...$content,
                'actionUrl' => $this->actionUrl,
                'actionLabel' => $this->actionLabel,
            ]);
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        $content = $this->render($notifiable);

        $notification = FilamentNotification::make()
            ->title(e($content['subject']))
            ->body(nl2br(e($content['body'])));

        if ($this->actionUrl !== null) {
            $notification->actions([Action::make('open')->label($this->actionLabel)->url($this->actionUrl)]);
        }

        return $notification->getDatabaseMessage();
    }

    /** @return array{subject: string, body: string} */
    private function render(object $notifiable): array
    {
        return app(TemplateRenderer::class)->render($this->code, ['nama' => (string) data_get($notifiable, 'name'), ...$this->data]);
    }
}
