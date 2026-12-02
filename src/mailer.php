<?php

use Aws\Sns\SnsClient;

// Write an opening notification directly from open_due_capsules().
function notify_insert(int $capsuleId, int $userId, string $recipient, string $message): void
{
    db_query(
        'INSERT INTO notifications (capsule_id, user_id, recipient, message) VALUES (?, ?, ?, ?)',
        [$capsuleId, $userId, $recipient, $message]
    );
}

// Queue a sealing notification after the capsule has been saved.
function publish_capsule_sealed(array $capsule): void
{
    $topicArn = config('SNS_TOPIC_ARN');
    if ($topicArn === null) {
        throw new RuntimeException('SNS_TOPIC_ARN is not configured.');
    }

    $capsuleId = (int) $capsule['id'];
    $event = [
        'schema_version' => 1,
        'event_id' => 'capsule.sealed:' . $capsuleId,
        'event_type' => 'capsule.sealed',
        'occurred_at' => to_utc($capsule['created_at'])->format('Y-m-d\TH:i:s.u\Z'),
        'capsule_id' => $capsuleId,
    ];

    $sns = new SnsClient([
        'region' => config('AWS_REGION', 'eu-central-1'),
        'version' => '2010-03-31',
    ]);
    $sns->publish([
        'TopicArn' => $topicArn,
        'Message' => json_encode($event, JSON_THROW_ON_ERROR),
    ]);
}
