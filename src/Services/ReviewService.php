<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Repositories\ClientRepository;
use App\Repositories\ReviewRepository;
use App\Repositories\TenantRepository;
use App\Support\Validator;

/** Gestión de comentarios y calificaciones con estrellas por estudio (Portal + Admin). */
final class ReviewService
{
    public function __construct(
        private readonly ReviewRepository $reviews,
        private readonly ClientRepository $clients,
        private readonly TenantRepository $tenants,
    ) {
    }

    /**
     * Datos públicos de comentarios + elegibilidad del cliente autenticado (si inició sesión).
     *
     * @param array<string, mixed>|null $client
     * @return array<string, mixed>
     */
    public function publicData(int $tenantId, ?array $client = null): array
    {
        $summary = $this->reviews->summary($tenantId, onlyVisible: true);
        $list = $this->reviews->listPublic($tenantId, 100);

        $eligible = [];
        $completedCount = 0;
        if ($client !== null && !empty($client['id'])) {
            $relatedIds = $this->clients->relatedIds($tenantId, $client);
            $eligible = $this->reviews->eligibleAppointmentsForClient($tenantId, $relatedIds);
            $completedCount = $this->reviews->countCompletedForClient($tenantId, $relatedIds);
        }

        return [
            'summary'                    => $summary,
            'reviews'                    => $list,
            'can_review'                 => $eligible !== [],
            'eligible_appointments'      => $eligible,
            'has_completed_appointments' => $completedCount > 0,
        ];
    }

    /**
     * Publica una reseña verificada (requiere cita completada en el estudio; 1 reseña por cita).
     *
     * @param array<string, mixed> $client
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function submitByClient(int $tenantId, array $client, array $input): array
    {
        $tenant = $this->tenants->findById($tenantId);
        if ($tenant !== null && isset($tenant['enable_reviews']) && !(bool) $tenant['enable_reviews']) {
            throw new ForbiddenException('Los comentarios no están habilitados en este estudio.');
        }

        $v = new Validator($input);
        $rating = $v->int('rating', required: true, min: 1, max: 5);
        $comment = $v->string('comment', required: true, min: 3, max: 1500);
        $requestedApptId = $v->int('appointment_id', min: 1);
        $v->validate();

        $relatedIds = $this->clients->relatedIds($tenantId, $client);
        $eligible = $this->reviews->eligibleAppointmentsForClient($tenantId, $relatedIds);

        if ($eligible === []) {
            $completedCount = $this->reviews->countCompletedForClient($tenantId, $relatedIds);
            if ($completedCount === 0) {
                throw new ForbiddenException('Solo los clientes con al menos una cita completada en este estudio pueden dejar un comentario.');
            }
            throw new ConflictException('Ya calificaste todas tus citas completadas en este estudio.', 'ALREADY_REVIEWED');
        }

        $chosenApptId = null;
        if ($requestedApptId !== null) {
            foreach ($eligible as $a) {
                if ((int) $a['id'] === $requestedApptId) {
                    $chosenApptId = $requestedApptId;
                    break;
                }
            }
            if ($chosenApptId === null) {
                throw new ConflictException('Esa cita no está disponible para calificar o ya cuenta con una reseña.', 'APPOINTMENT_NOT_ELIGIBLE');
            }
        } else {
            $chosenApptId = (int) $eligible[0]['id'];
        }

        $reviewId = $this->reviews->create(
            $tenantId,
            (int) $client['id'],
            $chosenApptId,
            (int) $rating,
            (string) $comment,
        );

        return [
            'review' => $this->reviews->find($tenantId, $reviewId),
            'public' => $this->publicData($tenantId, $client),
        ];
    }

    /**
     * Listado completo y estadísticas para el Panel Admin.
     *
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public function adminList(int $tenantId, array $query): array
    {
        $filter = is_string($query['filter'] ?? null) ? trim($query['filter']) : null;
        $ratingRaw = $query['rating'] ?? null;
        $rating = (is_numeric($ratingRaw) && (int) $ratingRaw >= 1 && (int) $ratingRaw <= 5) ? (int) $ratingRaw : null;

        return [
            'summary' => $this->reviews->summary($tenantId, onlyVisible: false),
            'reviews' => $this->reviews->listAdmin($tenantId, $filter, $rating, 200),
        ];
    }

    /**
     * Guarda o edita la respuesta pública del negocio en una reseña.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function reply(int $tenantId, int $id, array $input): array
    {
        $this->reviews->find($tenantId, $id)
            ?? throw new NotFoundException('El comentario no existe.');

        $v = new Validator($input);
        $reply = $v->string('owner_reply', max: 1500);
        $v->validate();

        $this->reviews->setReply($tenantId, $id, $reply);

        return [
            'review'  => $this->reviews->find($tenantId, $id),
            'summary' => $this->reviews->summary($tenantId, onlyVisible: false),
        ];
    }

    /**
     * Muestra u oculta una reseña del portal público.
     *
     * @return array<string, mixed>
     */
    public function setVisibility(int $tenantId, int $id, bool $isVisible): array
    {
        $this->reviews->find($tenantId, $id)
            ?? throw new NotFoundException('El comentario no existe.');

        $this->reviews->setVisibility($tenantId, $id, $isVisible);

        return [
            'review'  => $this->reviews->find($tenantId, $id),
            'summary' => $this->reviews->summary($tenantId, onlyVisible: false),
        ];
    }

    /** Resumen liviano para /api/public/config. @return array{average: float, total: int} */
    public function publicBadge(int $tenantId): array
    {
        try {
            $sum = $this->reviews->summary($tenantId, onlyVisible: true);

            return [
                'average' => $sum['average'],
                'total'   => $sum['total'],
            ];
        } catch (\Throwable) {
            return ['average' => 0.0, 'total' => 0];
        }
    }
}
