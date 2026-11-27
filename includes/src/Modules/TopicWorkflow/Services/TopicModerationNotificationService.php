<?php
declare(strict_types=1);

namespace App\Modules\TopicWorkflow\Services;

use App\Modules\Messages\Services\MessageService;
use App\Modules\Notifications\Services\NotificationDispatchService;
use App\Modules\Notifications\Services\NotificationTemplateService;
use PDO;
use Throwable;

final class TopicModerationNotificationService
{
    /** @return array{sent:list<string>,failed:list<string>} */
    public function sendRevision(PDO $pdo, array $topic, int $actorId, string $actorName, string $note, string $link, array $channels): array
    {
        $title = (string) ($topic['title'] ?? 'Konu');
        $message = '"' . $title . '" konunuz için revizyon istendi.' . "\n\n" . $note;
        return $this->deliver($pdo, 'topic_revision_requested', $topic, $actorId, $actorName, $link, $channels, $message, [
            'moderation_note_line' => ' Not: ' . $note,
            'message' => $message,
        ], true);
    }

    /** @return array{sent:list<string>,failed:list<string>} */
    public function sendPublication(PDO $pdo, array $topic, int $actorId, string $actorName, string $link, array $channels): array
    {
        $title = (string) ($topic['title'] ?? 'Konu');
        return $this->deliver($pdo, 'topic_published', $topic, $actorId, $actorName, $link, $channels, '"' . $title . '" konunuz yayımlandı.');
    }

    /** @return array{sent:list<string>,failed:list<string>} */
    private function deliver(
        PDO $pdo,
        string $event,
        array $topic,
        int $actorId,
        string $actorName,
        string $link,
        array $channels,
        string $message,
        array $payload = [],
        bool $revision = false
    ): array {
        $result = ['sent' => [], 'failed' => []];
        $recipientId = (int) ($topic['author_id'] ?? 0);
        $topicId = (int) ($topic['id'] ?? 0);
        $title = (string) ($topic['title'] ?? 'Konu');
        $notificationActor = $actorId > 0 && ($revision || $actorId !== $recipientId) ? $actorId : null;
        $deliveryId = bin2hex(random_bytes(12));
        foreach (array_intersect(['in_app', 'email', 'message'], $channels) as $channel) {
            try {
                if ($recipientId <= 0 || $topicId <= 0) throw new \RuntimeException('Konu yazarı bulunamadı.');
                if ($channel === 'message') {
                    // A selected private message must not fan out to unselected email/bell channels.
                    $linkLabel = $revision ? 'Konuyu düzenle' : 'Konuyu görüntüle';
                    $sent = (new MessageService())->sendMessage($pdo, $actorId, $recipientId,
                        $message . "\n\n" . $linkLabel . ': ' . $link, (string) ($GLOBALS['baseUri'] ?? ''), false);
                    $ok = !empty($sent['success']);
                } else {
                    $channelPayload = $payload;
                    if ($channel === 'email' && $revision) {
                        $templates = new NotificationTemplateService();
                        $template = $templates->get($pdo, $event);
                        $emailBody = $message;
                        if ($template && $templates->emailBodyFormat($template) === 'html') {
                            $emailBody = nl2br(htmlspecialchars($emailBody, ENT_QUOTES, 'UTF-8'));
                        }
                        $channelPayload['email_body'] = $emailBody;
                        $channelPayload['email_link'] = $link;
                    }
                    $ok = (new NotificationDispatchService())->dispatch($pdo, $event, $recipientId,
                        $notificationActor, 'topic', $topicId, array_merge($channelPayload, [
                            'actor_name' => $actorName,
                            'topic_title' => $title,
                            'link' => $link,
                            'dedupe_key' => $event . ':' . $topicId . ':' . $deliveryId . ':' . $channel,
                        ]), [$channel]);
                }
                $result[$ok ? 'sent' : 'failed'][] = $channel;
            } catch (Throwable $exception) {
                $result['failed'][] = $channel;
                if (function_exists('appLogException')) appLogException($exception, ['source' => self::class, 'topic_id' => $topicId, 'channel' => $channel]);
            }
        }
        return $result;
    }
}
