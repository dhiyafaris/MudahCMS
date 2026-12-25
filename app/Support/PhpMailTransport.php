<?php

namespace App\Support;

use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Message;
use Symfony\Component\Mime\MessageConverter;

/**
 * Hands email to the server with PHP's own mail(). For hosts that turn off proc_open(), which the
 * usual sendmail transport needs to start the mail program.
 */
class PhpMailTransport extends AbstractTransport
{
    protected function doSend(SentMessage $message): void
    {
        if (! function_exists('mail')) {
            throw new TransportException(__('cms.notifications.err_host_mail'));
        }

        /** @var Message $original */
        $original = $message->getOriginalMessage();
        $email = MessageConverter::toEmail($original);
        $headers = $email->getPreparedHeaders();
        $to = $headers->get('To')?->getBodyAsString() ?? '';
        $subject = $headers->get('Subject')?->getBodyAsString() ?? '';
        // mail() writes these two itself.
        $headers->remove('To');
        $headers->remove('Subject');
        $body = $email->getBody();
        foreach ($body->getPreparedHeaders()->all() as $header) {
            $headers->add($header);
        }

        // The address bounces go to. It ends up in a command line, so only plain addresses get in.
        $sender = $message->getEnvelope()->getSender()->getEncodedAddress();
        $options = preg_match('/^[A-Za-z0-9._+-]+@[A-Za-z0-9.-]+$/D', $sender) === 1 ? '-f'.$sender : '';

        error_clear_last();
        if (! @mail($to, $subject, $body->bodyToString(), rtrim($headers->toString()), $options)) {
            throw new TransportException(trim(__('cms.notifications.err_host_mail').' '.(error_get_last()['message'] ?? '')));
        }
    }

    public function __toString(): string
    {
        return 'php-mail://default';
    }
}
