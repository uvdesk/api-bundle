<?php

namespace Webkul\UVDesk\ApiBundle\EventListeners\API;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Webkul\UVDesk\ApiBundle\API;
use Webkul\UVDesk\CoreFrameworkBundle\Entity as CoreEntities;
use Webkul\UVDesk\CoreFrameworkBundle\Services\TicketService;
use Webkul\UVDesk\CoreFrameworkBundle\Services\UserService;

/**
 * Applies the access rules of the member panel to the api endpoints.
 */
class AccessControl
{
    const REQUIRED_PRIVILEGES = [
        API\Agents::class    => 'ROLE_AGENT_MANAGE_AGENT',
        API\Customers::class => 'ROLE_AGENT_MANAGE_CUSTOMER',
        API\Group::class     => 'ROLE_AGENT_MANAGE_GROUP',
        API\Team::class      => 'ROLE_AGENT_MANAGE_SUB_GROUP',
    ];

    private $userService;
    private $ticketService;
    private $entityManager;

    public function __construct(UserService $userService, TicketService $ticketService, EntityManagerInterface $entityManager)
    {
        $this->userService = $userService;
        $this->ticketService = $ticketService;
        $this->entityManager = $entityManager;
    }

    public function onKernelController(ControllerEvent $event)
    {
        $controller = $event->getController();
        $class = is_array($controller) && is_object($controller[0]) ? get_class($controller[0]) : null;

        if (isset(self::REQUIRED_PRIVILEGES[$class])) {
            $isGranted = $this->userService->isAccessAuthorized(self::REQUIRED_PRIVILEGES[$class]);
        } elseif (in_array($class, [API\Tickets::class, API\Threads::class], true)) {
            $ticket = $this->getRequestedTicket($event->getRequest());

            // Controllers already handle requests without a ticket, or with an unknown one
            $isGranted = empty($ticket) || $this->ticketService->isTicketAccessGranted($ticket);
        } else {
            return;
        }

        if (! $isGranted) {
            $event->setController(function () {
                return new JsonResponse([
                    'status'  => false,
                    'message' => 'You\'re not authorized to perform this action.',
                ], Response::HTTP_FORBIDDEN);
            });
        }
    }

    private function getRequestedTicket(Request $request)
    {
        $attributes = $request->attributes;

        if ($ticketId = $attributes->get('ticketId', $attributes->get('ticketid'))) {
            return $this->entityManager->getRepository(CoreEntities\Ticket::class)->findOneById($ticketId);
        }

        $thread = null;

        if ($attachmentId = $attributes->get('attachmentId')) {
            $attachment = $this->entityManager->getRepository(CoreEntities\Attachment::class)->findOneById($attachmentId);
            $thread = $attachment ? $attachment->getThread() : null;
        } elseif ($threadId = $attributes->get('threadId')) {
            $thread = $this->entityManager->getRepository(CoreEntities\Thread::class)->findOneById($threadId);
        }

        return $thread ? $thread->getTicket() : null;
    }
}
