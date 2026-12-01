<?php namespace App\Controllers\send_news_latter;

use App\Controllers\BaseController;
use App\Libraries\send_news_latter\Nl_sns_verifier;
use App\Models\send_news_latter\Nl_ses_event_model;

/**
 * Amazon SNS → https://canada.siaimmigration.com/send_news_latter/webhooks/ses
 * No CRM login (AWS calls it), so every message is checked by Nl_sns_verifier first:
 * real AWS signature + our own topic only. Bounces / complaints are then applied to the contact.
 */
class Webhooks extends BaseController
{
    public function ses()
    {
        $this->response->setContentType('text/plain'); // machine-to-machine: plain text answers
        if (strtolower((string) $this->request->getMethod()) !== 'post') {
            return $this->response->setStatusCode(405)->setBody('POST only');
        }
        $body = (string) $this->request->getBody();
        if ($body === '' || strlen($body) > 300 * 1024) {
            return $this->response->setStatusCode(400)->setBody('Bad request');
        }
        $m = json_decode($body, true);
        if (!is_array($m)) {
            return $this->response->setStatusCode(400)->setBody('Not JSON');
        }

        $why = Nl_sns_verifier::check($m);
        if ($why !== null) {
            log_message('warning', 'Newsletter SES webhook refused: ' . $why);
            return $this->response->setStatusCode(403)->setBody('Refused');
        }

        switch ($m['Type']) {
            case 'SubscriptionConfirmation':
                // Our topic (checked above) wants to send here: confirm by opening its link once.
                $url = (string) ($m['SubscribeURL'] ?? '');
                if (!Nl_sns_verifier::isSnsUrl($url)) {
                    return $this->response->setStatusCode(400)->setBody('Bad SubscribeURL');
                }
                $ch = curl_init($url);
                curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false]);
                curl_exec($ch);
                $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                log_message('info', 'Newsletter SES webhook: SNS subscription confirmed for ' . $m['TopicArn'] . ' (HTTP ' . $code . ')');
                return $this->response->setStatusCode($code === 200 ? 200 : 502)->setBody($code === 200 ? 'Subscribed' : 'Confirm failed');

            case 'Notification':
                $msg = json_decode((string) ($m['Message'] ?? ''), true);
                if (!is_array($msg)) {
                    return $this->response->setStatusCode(200)->setBody('Ignored (not an SES message)');
                }
                try {
                    $res = (new Nl_ses_event_model())->handle((string) $m['MessageId'], $msg);
                } catch (\Throwable $e) {
                    // 500 → SNS retries later, so nothing is lost while the DB is busy.
                    log_message('error', 'Newsletter SES webhook failed: ' . $e->getMessage());
                    return $this->response->setStatusCode(500)->setBody('Error');
                }
                return $this->response->setJSON(['ok' => true, 'result' => $res]);

            default: // UnsubscribeConfirmation etc.
                log_message('info', 'Newsletter SES webhook: ' . $m['Type'] . ' for ' . $m['TopicArn']);
                return $this->response->setStatusCode(200)->setBody('OK');
        }
    }
}
