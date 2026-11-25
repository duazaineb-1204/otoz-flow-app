<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * One alert (PLAN.md 3.6): stored for the bell and the Alerts page, and
 * emailed when critical. The text is translated in the browser from
 * `type` and `params` (alerts.types.<type>), so it follows the reader's
 * language.
 */
class FlowAlert extends Notification
{
    use Queueable;

    public const CRITICAL = 'critical';

    public const WARNING = 'warning';

    public const INFO = 'info';

    public const SUCCESS = 'success';

    /**
     * @param  string  $level  critical, warning, info or success
     * @param  string  $kind  mention, task, deadline or stage (Alerts filters)
     * @param  array<string, scalar|null>  $params
     */
    public function __construct(
        public string $type,
        public string $level,
        public string $kind,
        public ?int $carId = null,
        public ?string $folderNo = null,
        public array $params = [],
    ) {}

    /**
     * In-app always (filtered by the user's alert settings), and email for
     * critical alerts.
     *
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return $this->level === self::CRITICAL && $notifiable->email ? ['database', 'mail'] : ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(User $notifiable): array
    {
        return [
            'type' => $this->type,
            'level' => $this->level,
            'kind' => $this->kind,
            'carId' => $this->carId,
            'folderNo' => $this->folderNo,
            'params' => $this->params,
        ];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $locale = in_array($notifiable->locale, ['en', 'ja'], true) ? $notifiable->locale : 'en';

        return (new MailMessage)
            ->subject(trim(($this->folderNo ? $this->folderNo.' · ' : '').__("alerts.{$this->type}", $this->params, $locale)))
            ->line(__("alerts.{$this->type}", $this->params, $locale))
            ->action(__('alerts.open', [], $locale), $this->carId ? route('board', ['car' => $this->carId]) : route('alerts'));
    }

    /** Should this user get it, by their alert settings? */
    public static function wanted(User $user, string $level, string $kind): bool
    {
        $prefs = $user->alert_preferences ?? [];
        $category = match (true) {
            in_array($kind, ['mention', 'task'], true) => 'mentions',
            $level === self::SUCCESS => 'success',
            default => 'critical',
        };

        return (bool) ($prefs[$category] ?? true);
    }
}
