<?php

declare(strict_types=1);

namespace Vroum\Services;

use InvalidArgumentException;
use Vroum\Repositories\RecordRepository;
use Vroum\Support\FieldValidationException;
use Vroum\Support\ForbiddenStatusChangeException;
use Vroum\Support\OrderStatusRules;
use Vroum\Support\Permissions;
use Vroum\Support\TrashActionRefusedException;
use Vroum\Support\Period;

final class RecordService
{
    public function __construct(
        private readonly RecordRepository $records,
        private readonly AvailabilityService $availability
    ) {
    }

    public function list(string $entity, array $filters, ?array $user): array
    {
        return $this->records->listRecords(
            $entity,
            $filters,
            $this->ownerId($user),
            false,
            $this->page($filters['page'] ?? null)
        );
    }

    public function listPage(string $entity, array $filters, ?array $user): array
    {
        return $this->records->listRecordsPage(
            $entity,
            $filters,
            $this->ownerId($user),
            false,
            $this->page($filters['page'] ?? null)
        );
    }

    public function searchCatalog(array $filters, int $page, bool $includeUnavailable): array
    {
        return $this->records->searchCatalog($filters, $page, $includeUnavailable);
    }

    public function catalogPage(array $filters, int $page, int $pageSize = 12): array
    {
        return $this->records->catalogPage($filters, $page, $pageSize);
    }

    public function find(string $entity, int $id, ?array $user): ?array
    {
        return $this->records->find($entity, $id, $this->ownerId($user));
    }

    public function vehicleDetail(int $id): ?array
    {
        return $this->records->vehicleDetail($id);
    }

    public function vehicleReservations(int $id, string $today): array
    {
        return $this->records->vehicleReservations($id, $today);
    }

    public function similarVehicles(int $categoryId, int $exceptId): array
    {
        return $this->records->similarVehicles($categoryId, $exceptId);
    }

    public function rentalOptions(): array
    {
        return $this->records->rentalOptions();
    }

    public function rentalOptionExists(int $id): bool
    {
        return $this->records->rentalOptionExists($id);
    }

    /**
     * Rend un véhicule disponible ou indisponible pour les clients.
     * Retourne un message d'erreur, ou null si tout s'est bien passé.
     */
    public function setVehicleAvailability(int $id, bool $available, ?array $user = null): ?string
    {
        if ($this->records->vehicleDetail($id) === null) {
            return 'Véhicule introuvable.';
        }
        if (!$available) {
            $this->records->setProductStatus($id, 'hors_service', $this->actorId($user));

            return null;
        }

        $this->records->immediateTransaction(function () use ($id, $user): void {
            $this->records->setProductStatus($id, 'disponible', $this->actorId($user));
            foreach ($this->records->releaseVehicleReservations($id) as $orderId) {
                // Une location commencée se termine ; sinon la réservation est annulée.
                $target = $this->records->orderStatus($orderId, null) === 'en_cours' ? 'terminee' : 'annulee';
                $this->changeOrderStatus($orderId, $target, $user);
                $this->records->hideOrderFromCustomer($orderId);
            }
        });

        return null;
    }

    public function customerForUser(int $userId): ?array
    {
        return $this->records->customerForUser($userId);
    }

    public function formOptions(string $entity, ?array $user): array
    {
        return match ($entity) {
            'products' => ['categories' => $this->records->categories()],
            'orders' => [
                'isSelfBooking' => ($user['role'] ?? null) === 'utilisateur',
                'customer' => ($user['role'] ?? null) === 'utilisateur'
                    ? $this->customerForCurrentUser($user)
                    : null,
                'customers' => ($user['role'] ?? null) === 'utilisateur'
                    ? []
                    : $this->records->listRecords(
                        'customers',
                        ['sort' => 'name', 'direction' => 'asc'],
                        $this->ownerId($user),
                        false,
                        1,
                        100
                    ),
                'products' => $this->records->activeProducts(),
                'rentalOptions' => $this->records->rentalOptions(),
            ],
            default => [],
        };
    }

    public function create(string $entity, array $input, ?array $user): int
    {
        return match ($entity) {
            'customers' => $this->records->createCustomer(
                $this->customerData($input),
                Permissions::canAccessAllRecords($user['role'] ?? null)
                    ? null
                    : $this->requiredUserId($user),
                $this->actorId($user)
            ),
            'products' => $this->records->createProduct($this->productData($input), $this->actorId($user)),
            'orders' => $this->records->createOrder(
                $this->orderData($input, $user),
                $this->ownerId($user),
                function (int $productId, string $pickupDate, string $returnDate, int $fieldIndex): void {
                    if (!$this->availability->isAvailable($productId, $pickupDate, $returnDate)) {
                        throw new FieldValidationException(
                            'product_id_' . $fieldIndex,
                            "Cette voiture n'est plus disponible sur ces dates"
                        );
                    }
                },
                $this->actorId($user)
            ),
            default => throw new InvalidArgumentException('Type de fiche inconnu.'),
        };
    }

    public function update(string $entity, int $id, array $input, ?array $user): bool
    {
        if ($this->find($entity, $id, $user) === null) {
            return false;
        }

        return match ($entity) {
            'customers' => $this->records->updateCustomer(
                $id,
                $this->customerData($input),
                $this->ownerId($user),
                $this->actorId($user)
            ),
            'products' => $this->records->updateProduct(
                $id,
                $this->productData($input, $id),
                $this->actorId($user)
            ),
            'orders' => $this->updateOrder($id, $input, $user),
            default => throw new InvalidArgumentException('Type de fiche inconnu.'),
        };
    }

    /**
     * Seul point d'entrée pour changer le statut d'une réservation : vérifie la propriété, le rôle
     * et la transition, met à jour la réservation et écrit l'historique dans la même transaction.
     *
     * @return bool false si la réservation est introuvable (ou appartient à un autre client)
     * @throws FieldValidationException si la transition est interdite
     * @throws ForbiddenStatusChangeException si le rôle n'a pas ce droit
     */
    public function changeOrderStatus(int $id, string $newStatus, ?array $user): bool
    {
        return $this->records->immediateTransaction(function () use ($id, $newStatus, $user): bool {
            $oldStatus = $this->records->orderStatus($id, $this->ownerId($user));
            if ($oldStatus === null) {
                return false;
            }
            OrderStatusRules::assertAllowed($oldStatus, $newStatus, $user['role'] ?? null);
            $this->records->writeOrderStatus($id, $oldStatus, $newStatus, $this->actorId($user));
            if ($newStatus === 'terminee') {
                $this->records->releaseCompletedOrder($id, $this->actorId($user));
            }

            return true;
        });
    }

    public function orderStatusHistory(int $id, ?array $user): array
    {
        return $this->records->orderStatus($id, $this->ownerId($user)) === null
            ? []
            : $this->records->orderStatusHistory($id);
    }

    /**
     * Modifie dates, lieux et statut d'une réservation. Les champs absents de $input gardent leur
     * valeur. Le contrôle de disponibilité (en excluant la réservation elle-même) est exécuté dans
     * la même transaction ; le statut passe par changeOrderStatus() et tout est annulé s'il échoue.
     */
    private function updateOrder(int $id, array $input, ?array $user): bool
    {
        return $this->records->immediateTransaction(function () use ($id, $input, $user): bool {
            $newStatus = null;
            $updated = $this->updateOrderDetails($id, $input, $user, $newStatus);
            if ($updated && $newStatus !== null) {
                $this->changeOrderStatus($id, $newStatus, $user);
            }

            return $updated;
        });
    }

    private function updateOrderDetails(int $id, array $input, ?array $user, ?string &$newStatus): bool
    {
        return $this->records->updateOrder(
            $id,
            $this->ownerId($user),
            function (array $current) use ($id, $input, $user, &$newStatus): array {
                $value = static fn (string $key): mixed => array_key_exists($key, $input)
                    ? $input[$key]
                    : $current[$key];
                $activeStatuses = ['en_attente', 'confirmee', 'en_cours'];
                $editableStatuses = ['en_attente', 'confirmee'];

                $status = (string) $current['status'];
                if (array_key_exists('status', $input) && $input['status'] !== $status) {
                    OrderStatusRules::assertAllowed($status, $input['status'], $user['role'] ?? null);
                    $status = $newStatus = (string) $input['status'];
                }

                $pickupDate = $this->orderDate(
                    $value('pickup_date'),
                    'pickup_date',
                    'Saisissez une date de départ valide.'
                );
                $returnDate = $this->orderDate(
                    $value('return_date'),
                    'return_date',
                    'Saisissez une date de retour valide.'
                );
                $pickupLocation = $this->orderText(
                    $value('pickup_location'),
                    'pickup_location',
                    'Le lieu de départ est obligatoire.'
                );
                $returnLocation = $this->orderText(
                    $value('return_location'),
                    'return_location',
                    'Le lieu de retour est obligatoire.'
                );

                $datesChanged = $pickupDate !== $current['pickup_date']
                    || $returnDate !== $current['return_date'];
                $locationsChanged = $pickupLocation !== $current['pickup_location']
                    || $returnLocation !== $current['return_location'];

                $hasReleasedLine = count(array_filter(
                    $current['lines'],
                    static fn (array $line): bool => $line['released_at'] !== null
                )) > 0;
                if ($datesChanged && $hasReleasedLine) {
                    throw new FieldValidationException(
                        'pickup_date',
                        'Les dates ne peuvent plus changer après la libération d’une voiture.'
                    );
                }

                if (($datesChanged || $locationsChanged)
                    && !in_array($current['status'], $editableStatuses, true)
                ) {
                    throw new FieldValidationException(
                        'pickup_date',
                        'Cette réservation ne peut plus être modifiée (statut : '
                        . $this->orderStatusLabel((string) $current['status']) . ').'
                    );
                }
                if ($pickupDate !== $current['pickup_date']) {
                    $today = (new \DateTimeImmutable('today', new \DateTimeZone('UTC')))->format('Y-m-d');
                    if ($pickupDate < $today) {
                        throw new FieldValidationException(
                            'pickup_date',
                            'La date de départ ne peut pas être antérieure à aujourd’hui.'
                        );
                    }
                }
                if ($returnDate <= $pickupDate) {
                    throw new FieldValidationException(
                        'return_date',
                        'La date de retour doit être postérieure à la date de départ.'
                    );
                }

                if ($datesChanged && in_array($status, $activeStatuses, true)) {
                    foreach ($current['lines'] as $line) {
                        if ($line['released_at'] !== null) {
                            continue;
                        }
                        if (!$this->availability->isAvailable(
                            (int) $line['product_id'],
                            $pickupDate,
                            $returnDate,
                            $id
                        )) {
                            throw new FieldValidationException(
                                'pickup_date',
                                $line['name'] . ' n’est pas disponible sur ces dates.'
                            );
                        }
                    }
                }

                return [
                    'audit' => $newStatus === null,
                    'pickup_date' => $pickupDate,
                    'return_date' => $returnDate,
                    'pickup_location' => $pickupLocation,
                    'return_location' => $returnLocation,
                ];
            },
            $this->actorId($user)
        );
    }

    private function orderStatusLabel(string $status): string
    {
        return [
            'en_attente' => 'en attente',
            'confirmee' => 'confirmée',
            'en_cours' => 'en cours',
            'terminee' => 'terminée',
            'annulee' => 'annulée',
        ][$status] ?? $status;
    }

    public function softDelete(string $entity, int $id, ?array $user): bool
    {
        return $this->find($entity, $id, $user) !== null
            && $this->records->softDelete($entity, $id, $this->ownerId($user), $this->actorId($user));
    }

    public function restore(string $entity, int $id, ?array $user): bool
    {
        // Règle des données liées : restaurer un client ou une voiture ne restaure jamais ses
        // réservations, et une réservation ne revient pas si son client ou une voiture est encore
        // dans la corbeille (elle pointerait vers une fiche invisible).
        if ($entity === 'orders') {
            $parents = $this->records->orderTrashedParents($id, $this->ownerId($user));
            if ($parents['customer'] || $parents['vehicle']) {
                $missing = match (true) {
                    $parents['customer'] && $parents['vehicle'] => 'un client et un véhicule placés',
                    $parents['customer'] => 'un client placé',
                    default => 'un véhicule placé',
                };
                $restoreFirst = match (true) {
                    $parents['customer'] && $parents['vehicle'] => 'le client et le véhicule',
                    $parents['customer'] => 'le client',
                    default => 'le véhicule',
                };
                throw new TrashActionRefusedException(
                    "Cette réservation concerne $missing dans la corbeille : restaurez d’abord $restoreFirst."
                );
            }
        }

        return $this->records->restore($entity, $id, $this->ownerId($user), $this->actorId($user));
    }

    /**
     * Suppression définitive, réservée à l'administrateur et limitée aux éléments de la corbeille.
     *
     * @return bool false si l'élément n'est pas dans la corbeille (ou si le rôle n'est pas autorisé)
     * @throws TrashActionRefusedException si des réservations liées bloquent la suppression
     */
    public function purge(string $entity, int $id, ?array $user): bool
    {
        if (!Permissions::allows($user['role'] ?? null, 'purge_trash')) {
            return false;
        }
        if ($this->records->findTrashed($entity, $id) === null) {
            return false;
        }
        $linked = $this->records->purgeBlockers($entity, $id);
        if ($linked > 0) {
            $noun = $linked === 1 ? 'réservation' : 'réservations';
            throw new TrashActionRefusedException(
                $entity === 'customers'
                    ? "Ce client ne peut pas être supprimé définitivement : il est lié à $linked $noun"
                        . ' (corbeille comprise). Supprimez d’abord définitivement ces réservations.'
                    : "Ce véhicule ne peut pas être supprimé définitivement : il apparaît dans $linked $noun"
                        . ' (corbeille comprise). Supprimez d’abord définitivement ces réservations.'
            );
        }

        return $this->records->purge($entity, $id, isset($user['id']) ? (int) $user['id'] : null);
    }

    public function trash(?array $user): array
    {
        $trash = [];
        $deletePermissions = [
            'customers' => 'customers.delete',
            'products' => 'products.delete',
            'orders' => 'orders.delete',
        ];
        foreach ($deletePermissions as $entity => $permission) {
            if (!Permissions::allows($user['role'] ?? null, $permission)) {
                continue;
            }
            foreach ($this->records->listRecords(
                $entity,
                ['sort' => 'created_at'],
                $this->ownerId($user),
                true,
                1,
                100
            ) as $record) {
                $record['entity'] = $entity;
                $trash[] = $record;
            }
        }

        return $trash;
    }

    public function dashboard(?array $user, ?Period $period = null): array
    {
        $dashboard = $this->records->dashboard($this->ownerId($user), $period ?? Period::forDashboard(null));
        // Alertes réservées à la gestion (gestionnaire, administrateur), jamais calculées pour les autres.
        if (Permissions::allows($user['role'] ?? null, 'view_dashboard')) {
            $dashboard['alerts'] = $this->records->dashboardAlerts();
        }

        return $dashboard;
    }

    private function customerData(array $input): array
    {
        $name = $this->requiredText($input, 'name', 120, 'Le nom du client est obligatoire.');
        $email = $this->optionalText($input, 'email', 254);
        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Saisissez une adresse e-mail valide.');
        }

        return [
            'name' => $name,
            'email' => $email,
            'phone' => $this->optionalText($input, 'phone', 40),
            'address' => $this->optionalText($input, 'address', 500),
        ];
    }

    private function productData(array $input, ?int $exceptId = null): array
    {
        $categoryId = $this->positiveInteger(
            $input['category_id'] ?? null,
            'Choisissez une catégorie.',
            'category_id'
        );
        $pricePerDay = $this->amountAriary($input['price_per_day'] ?? null, 'price_per_day');
        $depositAmount = $this->amountAriary($input['deposit_amount'] ?? null, 'deposit_amount');
        $plateNumber = $this->requiredText(
            $input,
            'plate_number',
            20,
            'La plaque d’immatriculation est obligatoire.',
            true
        );
        if (!$this->records->categoryExists($categoryId)) {
            $this->fail('La catégorie choisie est introuvable.', 'category_id');
        }
        if ($this->records->plateNumberExists($plateNumber, $exceptId)) {
            $this->fail('Cette plaque d’immatriculation est déjà utilisée.', 'plate_number');
        }
        $transmission = $this->enumValue(
            $input['transmission'] ?? null,
            ['manuelle', 'automatique'],
            'Choisissez une transmission valide.',
            'transmission'
        );
        $fuel = $this->enumValue(
            $input['fuel'] ?? null,
            ['essence', 'diesel', 'hybride', 'électrique'],
            'Choisissez un carburant valide.',
            'fuel'
        );
        $status = $this->enumValue(
            $input['status'] ?? 'disponible',
            ['disponible', 'maintenance', 'hors_service'],
            'Choisissez un statut valide.',
            'status'
        );
        $airConditioning = $input['air_conditioning'] ?? null;
        if (!is_string($airConditioning) || !in_array($airConditioning, ['0', '1'], true)) {
            $this->fail('Indiquez si le véhicule dispose de la climatisation.', 'air_conditioning');
        }

        return [
            'category_id' => $categoryId,
            'brand' => $this->requiredText($input, 'brand', 100, 'La marque du véhicule est obligatoire.', true),
            'model' => $this->requiredText($input, 'model', 120, 'Le modèle du véhicule est obligatoire.', true),
            'year' => $this->integerRange($input['year'] ?? null, 1886, 2100, 'Saisissez une année valide.', 'year'),
            'seats' => $this->integerRange(
                $input['seats'] ?? null,
                1,
                100,
                'Saisissez un nombre de places valide.',
                'seats'
            ),
            'transmission' => $transmission,
            'fuel' => $fuel,
            'doors' => $this->integerRange(
                $input['doors'] ?? null,
                1,
                10,
                'Saisissez un nombre de portes valide.',
                'doors'
            ),
            'luggage' => $this->integerRange(
                $input['luggage'] ?? null,
                0,
                100,
                'Saisissez une capacité de bagages valide.',
                'luggage'
            ),
            'air_conditioning' => (int) $airConditioning,
            'price_per_day' => $pricePerDay,
            'deposit_amount' => $depositAmount,
            'image_path' => $this->optionalText($input, 'image_path', 500, true),
            'status' => $status,
            'plate_number' => $plateNumber,
            'description' => $this->optionalText($input, 'description', 2000, true),
        ];
    }

    private function orderData(array $input, ?array $user): array
    {
        if (($user['role'] ?? null) === 'utilisateur') {
            $customer = $this->customerForCurrentUser($user);
            if ($customer === null) {
                throw new FieldValidationException(
                    'customer_id',
                    'Aucune fiche client active n’est associée à votre compte.'
                );
            }
            $customerId = (int) $customer['id'];
        } else {
            $customerId = $this->orderInteger(
                $input['customer_id'] ?? null,
                'customer_id',
                'Choisissez un client.'
            );
        }

        $pickupDate = $this->orderDate(
            $input['pickup_date'] ?? null,
            'pickup_date',
            'Saisissez une date de départ valide.'
        );
        $today = new \DateTimeImmutable('today', new \DateTimeZone('UTC'));
        if ($pickupDate < $today->format('Y-m-d')) {
            throw new FieldValidationException(
                'pickup_date',
                'La date de départ ne peut pas être antérieure à aujourd’hui.'
            );
        }
        $returnDate = $this->orderDate(
            $input['return_date'] ?? null,
            'return_date',
            'Saisissez une date de retour valide.'
        );
        if ($returnDate <= $pickupDate) {
            throw new FieldValidationException(
                'return_date',
                'La date de retour doit être postérieure à la date de départ.'
            );
        }
        $productIds = $input['product_id'] ?? [];
        $optionIdsByLine = $input['option_ids'] ?? [];
        if (!is_array($productIds)) {
            throw new FieldValidationException('product_id_0', 'Choisissez au moins une voiture.');
        }
        if (!is_array($optionIdsByLine)) {
            throw new FieldValidationException('option_ids_0', 'Les options sélectionnées sont invalides.');
        }

        $lines = [];
        $seenProducts = [];
        foreach ($productIds as $index => $productIdValue) {
            $fieldIndex = filter_var((string) $index, FILTER_VALIDATE_INT);
            if ($fieldIndex === false || $fieldIndex < 0) {
                throw new FieldValidationException('product_id_0', 'Une ligne de voiture est invalide.');
            }
            $productField = 'product_id_' . $fieldIndex;
            $optionField = 'option_ids_' . $fieldIndex;
            $selectedOptionIds = $optionIdsByLine[$index] ?? [];
            if (!is_array($selectedOptionIds)) {
                throw new FieldValidationException($optionField, 'Les options sélectionnées sont invalides.');
            }
            if ($productIdValue === '' || $productIdValue === null) {
                if ($selectedOptionIds !== []) {
                    throw new FieldValidationException($productField, 'Choisissez une voiture pour ses options.');
                }
                continue;
            }
            $productId = $this->orderInteger(
                $productIdValue,
                $productField,
                'Choisissez une voiture valide.'
            );
            if (isset($seenProducts[$productId])) {
                throw new FieldValidationException(
                    $productField,
                    'Cette voiture ne peut apparaître qu’une seule fois dans la réservation.'
                );
            }
            $seenProducts[$productId] = true;

            $normalizedOptions = [];
            foreach ($selectedOptionIds as $optionIdValue) {
                $optionId = $this->orderInteger(
                    $optionIdValue,
                    $optionField,
                    'Choisissez une option valide.'
                );
                if (
                    isset($normalizedOptions[$optionId])
                    || !$this->records->rentalOptionExists($optionId)
                ) {
                    throw new FieldValidationException($optionField, 'Une option sélectionnée est invalide.');
                }
                $normalizedOptions[$optionId] = $optionId;
            }

            $lines[] = [
                'product_id' => $productId,
                'quantity' => 1,
                'rental_option_ids' => array_values($normalizedOptions),
                'field_index' => $fieldIndex,
            ];
        }
        if ($lines === []) {
            throw new FieldValidationException('product_id_0', 'Choisissez au moins une voiture.');
        }

        $reference = 'VRM-' . gmdate('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));

        return [
            'customer_id' => $customerId,
            'reference' => $reference,
            'pickup_date' => $pickupDate,
            'return_date' => $returnDate,
            'pickup_location' => $this->orderText(
                $input['pickup_location'] ?? null,
                'pickup_location',
                'Le lieu de départ est obligatoire.'
            ),
            'return_location' => $this->orderText(
                $input['return_location'] ?? null,
                'return_location',
                'Le lieu de retour est obligatoire.'
            ),
            'lines' => $lines,
        ];
    }

    private function orderInteger(mixed $value, string $field, string $message): int
    {
        $integer = filter_var($value, FILTER_VALIDATE_INT);
        if ($integer === false || $integer < 1) {
            throw new FieldValidationException($field, $message);
        }

        return $integer;
    }

    private function orderDate(mixed $value, string $field, string $message): string
    {
        if (!is_string($value)) {
            throw new FieldValidationException($field, $message);
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new FieldValidationException($field, $message);
        }

        return $value;
    }

    private function orderText(mixed $value, string $field, string $message): string
    {
        if (!is_string($value) || trim($value) === '' || mb_strlen(trim($value), 'UTF-8') > 250) {
            throw new FieldValidationException($field, $message);
        }

        return trim($value);
    }

    private function requiredText(
        array $input,
        string $key,
        int $maxLength,
        string $message,
        bool $asFieldError = false
    ): string {
        $value = $input[$key] ?? null;
        if (!is_string($value)) {
            $this->fail($message, $asFieldError ? $key : null);
        }
        $value = trim($value);
        if ($value === '' || mb_strlen($value, 'UTF-8') > $maxLength) {
            $this->fail($message, $asFieldError ? $key : null);
        }

        return $value;
    }

    private function optionalText(
        array $input,
        string $key,
        int $maxLength,
        bool $asFieldError = false
    ): ?string {
        $value = $input[$key] ?? '';
        if (!is_string($value)) {
            $this->fail('Un champ de formulaire est invalide.', $asFieldError ? $key : null);
        }
        $value = trim($value);
        if (mb_strlen($value, 'UTF-8') > $maxLength) {
            $this->fail('Un champ dépasse la longueur maximale autorisée.', $asFieldError ? $key : null);
        }

        return $value === '' ? null : $value;
    }

    private function positiveInteger(mixed $value, string $message, ?string $field = null): int
    {
        $integer = filter_var($value, FILTER_VALIDATE_INT);
        if ($integer === false || $integer < 1) {
            $this->fail($message, $field);
        }

        return $integer;
    }

    private function amountAriary(mixed $value, ?string $field = null): int
    {
        $message = 'Saisissez un montant en Ariary : nombre entier positif ou nul, sans centimes.';
        $value = is_string($value) || is_int($value) ? trim((string) $value) : '';
        if (preg_match('/\A(?:0|[1-9][0-9]{0,8})\z/', $value) !== 1) {
            $this->fail($message, $field);
        }

        return (int) $value;
    }

    private function enumValue(mixed $value, array $allowed, string $message, ?string $field = null): string
    {
        if (!is_string($value) || !in_array($value, $allowed, true)) {
            $this->fail($message, $field);
        }

        return $value;
    }

    private function integerRange(
        mixed $value,
        int $minimum,
        int $maximum,
        string $message,
        ?string $field = null
    ): int {
        $integer = filter_var($value, FILTER_VALIDATE_INT);
        if ($integer === false || $integer < $minimum || $integer > $maximum) {
            $this->fail($message, $field);
        }

        return $integer;
    }

    /** Lève une erreur rattachée à un champ du formulaire si $field est fourni. */
    private function fail(string $message, ?string $field = null): never
    {
        throw $field === null
            ? new InvalidArgumentException($message)
            : new FieldValidationException($field, $message);
    }

    private function isoDate(mixed $value, string $message): string
    {
        if (!is_string($value)) {
            throw new InvalidArgumentException($message);
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException($message);
        }

        return $value;
    }

    private function requiredUserId(?array $user): int
    {
        $userId = filter_var($user['id'] ?? null, FILTER_VALIDATE_INT);
        if ($userId === false || $userId < 1) {
            throw new InvalidArgumentException('Une session authentifiée est requise.');
        }

        return $userId;
    }

    private function customerForCurrentUser(?array $user): ?array
    {
        $userId = $this->requiredUserId($user);
        $customer = $this->records->customerForUser($userId);
        if ($customer !== null) {
            return $customer;
        }

        $name = trim((string) ($user['display_name'] ?? ''));
        if ($name === '') {
            return null;
        }
        $email = trim((string) ($user['email'] ?? ''));
        $this->records->createCustomer([
            'name' => $name,
            'email' => $email === '' ? null : $email,
            'phone' => null,
            'address' => null,
        ], $userId);

        return $this->records->customerForUser($userId);
    }

    private function ownerId(?array $user): ?int
    {
        if ($user === null) {
            return null;
        }

        if (Permissions::canAccessAllRecords($user['role'] ?? null)) {
            return null;
        }

        return $this->requiredUserId($user);
    }

    private function actorId(?array $user): ?int
    {
        return isset($user['id']) ? (int) $user['id'] : null;
    }

    private function page(mixed $value): int
    {
        $page = filter_var($value, FILTER_VALIDATE_INT);

        return $page === false ? 1 : max(1, min(100000, $page));
    }
}
