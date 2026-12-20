<?php

declare(strict_types=1);

namespace App\User\Security;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Пока действует временный пароль, который знает администратор, открыта только его смена.
 * Выход обрабатывает сам firewall, до этого слушателя.
 */
// Приоритет ниже firewall (8): к этому моменту пользователь уже известен.
#[AsEventListener(event: KernelEvents::REQUEST, priority: 7)]
final class PasswordChangeGuard
{
    private const string ROUTE = 'admin_password';

    public function __construct(
        private readonly TokenStorageInterface $tokens,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest() || self::ROUTE === $event->getRequest()->attributes->get('_route')) {
            return;
        }

        $user = $this->tokens->getToken()?->getUser();
        if ($user instanceof AdminPrincipal && $user->mustChangePassword) {
            $event->setResponse(new RedirectResponse($this->urls->generate(self::ROUTE)));
        }
    }
}
