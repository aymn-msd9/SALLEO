<?php

namespace App\Mailer;

use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\Mailer\Transport\Dsn;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Symfony\Component\Mailer\Transport\TransportFactoryInterface;
use Symfony\Component\Mailer\Transport\TransportInterface;

#[AsDecorator('mailer.transport_factory.smtp')]
final class SmtpTimeoutFactory implements TransportFactoryInterface
{
    public function __construct(private readonly TransportFactoryInterface $inner)
    {
    }

    public function supports(Dsn $dsn): bool
    {
        return $this->inner->supports($dsn);
    }

    public function create(Dsn $dsn): TransportInterface
    {
        $transport = $this->inner->create($dsn);
        if ($transport instanceof SmtpTransport && $transport->getStream() instanceof SocketStream) {
            $transport->getStream()->setTimeout(2);
        }

        return $transport;
    }
}
