<?php

namespace App\Notification\Presentation\Console;

use App\Notification\Application\ConsumeMessage;
use App\Notification\Application\Outbox;
use App\Notification\Application\PublishMessage;
use App\Notification\Infrastructure\Delivery\EmailProvider;

final class RunNotifications
{
    public function __construct(private Outbox $outbox, private PublishMessage $publisher, private ConsumeMessage $consumer, private EmailProvider $provider) {}

    public function run(array $argv): void
    {
        $command = NotificationCommand::tryFrom($argv[1] ?? '');
        switch ($command) {
            case NotificationCommand::Failed:
                echo json_encode($this->outbox->failed(), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
                exit;
            case NotificationCommand::Retry:
                exit($this->outbox->retry($argv[2] ?? '') ? 0 : 1);
            case NotificationCommand::Reminders:
                echo $this->outbox->reminders().PHP_EOL;
                exit;
            case NotificationCommand::Publish:
                while ($this->publisher->publish()) {
                }
                exit;
            case NotificationCommand::Consume:
            case NotificationCommand::Work:
                break;
            default:
                exit("Use publish, consume, reminders, work, failed or retry UUID\n");
        }

        $send = $this->provider->sender();
        if ($command === NotificationCommand::Consume) {
            while ($this->consumer->consume($send)) {
            }
            exit;
        }

        $nextScan = 0;
        for (; ;) {
            if (time() >= $nextScan) {
                $this->outbox->reminders();
                $nextScan = time() + 60;
            }
            $published = $this->publisher->publish();
            if (! $this->consumer->consume($send) && ! $published) {
                sleep(1);
            }
        }

    }
}
