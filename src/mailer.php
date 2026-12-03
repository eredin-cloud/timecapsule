<?php

use Aws\SesV2\SesV2Client;
use Aws\Sns\SnsClient;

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

// Send a link to an already public capsule and return the SES acceptance ID.
function send_capsule_link_email(int $capsuleId, string $recipient): string
{
    $sender = config('SES_FROM_EMAIL', '');
    if (filter_var($sender, FILTER_VALIDATE_EMAIL) === false) {
        throw new RuntimeException('SES_FROM_EMAIL must be a valid email address.');
    }

    $baseUrl = config('APP_URL', '');
    $urlParts = parse_url($baseUrl);
    if (filter_var($baseUrl, FILTER_VALIDATE_URL) === false
        || !in_array(strtolower($urlParts['scheme'] ?? ''), ['http', 'https'], true)
        || isset($urlParts['user']) || isset($urlParts['pass'])
        || isset($urlParts['query']) || isset($urlParts['fragment'])) {
        throw new RuntimeException('APP_URL must be an HTTP or HTTPS base URL.');
    }

    $link = rtrim($baseUrl, '/') . '/capsules/' . $capsuleId;
    $ses = new SesV2Client([
        'region' => config('AWS_REGION', 'eu-central-1'),
        'version' => '2019-09-27',
        'retries' => 0, // A timeout after acceptance could otherwise send a second email.
        'http' => ['connect_timeout' => 1.0, 'timeout' => 4.0],
    ]);
    $result = $ses->sendEmail([
        'FromEmailAddress' => $sender,
        'Destination' => ['ToAddresses' => [$recipient]],
        'Content' => [
            'Simple' => [
                'Subject' => ['Data' => 'A TimeCapsule is ready to open', 'Charset' => 'UTF-8'],
                'Body' => [
                    'Text' => [
                        'Data' => "Someone shared an opened TimeCapsule with you.\n\nOpen it here: $link\n",
                        'Charset' => 'UTF-8',
                    ],
                ],
            ],
        ],
    ]);
    return $result['MessageId'];
}
