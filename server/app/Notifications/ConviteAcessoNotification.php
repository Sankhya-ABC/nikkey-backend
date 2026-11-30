<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * E-mail com o link para o usuário criar a senha (convite) ou redefinir a senha (esqueci a senha).
 */
class ConviteAcessoNotification extends Notification
{
    use Queueable;

    public function __construct(
        private string $token,
        private bool $redefinicao = false,
        private ?string $nomeCliente = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $rota = $this->redefinicao ? 'redefinir-senha' : 'definir-senha';
        $url = rtrim(config('app.frontend_url'), '/') . '/' . $rota
            . '?token=' . urlencode($this->token) . '&email=' . urlencode($notifiable->email);

        if ($this->redefinicao) {
            return (new MailMessage)
                ->subject('Portal Nikkey — redefinição de senha')
                ->greeting('Olá, ' . $notifiable->name)
                ->line('Recebemos um pedido para redefinir a sua senha do Portal Nikkey.')
                ->action('Redefinir senha', $url)
                ->line('O link vale por ' . config('auth.passwords.users.expire') . ' minutos.')
                ->line('Se não foi você, ignore este e-mail: a senha atual continua valendo.');
        }

        $horas = intdiv((int) config('auth.passwords.convites.expire'), 60);

        return (new MailMessage)
            ->subject('Portal Nikkey — seu acesso foi liberado')
            ->greeting('Olá, ' . $notifiable->name)
            ->line('O acesso ao Portal do Cliente Nikkey foi liberado'
                . ($this->nomeCliente ? ' para ' . $this->nomeCliente : '') . '.')
            ->line('No portal você acompanha as ordens de serviço, as visitas, os certificados e os relatórios.')
            ->action('Criar minha senha', $url)
            ->line("O link vale por {$horas} horas. Depois disso, peça um novo convite à Nikkey.");
    }
}
