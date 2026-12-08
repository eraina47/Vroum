<?php

declare(strict_types=1);

namespace Vroum\Services;

use InvalidArgumentException;
use Vroum\Repositories\RecordRepository;
use Vroum\Support\Permissions;

final class RecordService
{
    public function __construct(private readonly RecordRepository $records)
    {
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

<<<<<<< HEAD
    public function searchCatalog(array $filters, int $page, bool $includeUnavailable): array
    {
        return $this->records->searchCatalog($filters, $page, $includeUnavailable);
=======
    public function catalogPage(array $filters, int $page, int $pageSize = 12): array
    {
        return $this->records->catalogPage($filters, $page, $pageSize);
>>>>>>> 7daf91e5ff740213ac3a5d9e2661933699b5a585
    }

    public function find(string $entity, int $id, ?array $user): ?array
    {
        return $this->records->find($entity, $id, $this->ownerId($user));
    }

    public function formOptions(string $entity, ?array $user): array
    {
        return match ($entity) {
            'products' => ['categories' => $this->records->categories()],
            'orders' => [
                'customers' => $this->records->listRecords(
                    'customers',
                    ['sort' => 'name', 'direction' => 'asc'],
                    $this->ownerId($user),
                    false,
                    1,
                    100
                ),
                'products' => $this->records->activeProducts(),
            ],
            default => [],
        };
    }

    public function create(string $entity, array $input, ?array $user): int
    {
        return match ($entity) {
            'customers' => $this->records->createCustomer(
                $this->customerData($input),
                $this->requiredUserId($user)
            ),
            'products' => $this->records->createProduct($this->productData($input)),
            'orders' => $this->records->createOrder(
                $this->orderData($input),
                $this->ownerId($user)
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
                $this->ownerId($user)
            ),
            'products' => $this->records->updateProduct($id, $this->productData($input, $id)),
            'orders' => $this->records->updateOrderStatus(
                $id,
                $this->orderStatus($input['status'] ?? null),
                $this->ownerId($user)
            ),
            default => throw new InvalidArgumentException('Type de fiche inconnu.'),
        };
    }

    public function softDelete(string $entity, int $id, ?array $user): bool
    {
        return $this->find($entity, $id, $user) !== null
            && $this->records->softDelete($entity, $id, $this->ownerId($user));
    }

    public function restore(string $entity, int $id, ?array $user): bool
    {
        return $this->records->restore($entity, $id, $this->ownerId($user));
    }

    public function trash(?array $user): array
    {
        $trash = [];
        foreach (['customers', 'products', 'orders'] as $entity) {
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

    public function dashboard(?array $user): array
    {
        return $this->records->dashboard($this->ownerId($user));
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
        $categoryId = $this->positiveInteger($input['category_id'] ?? null, 'Choisissez une catégorie.');
        $pricePerDay = $this->priceCents($input['price_per_day'] ?? null);
        $depositAmount = $this->priceCents($input['deposit_amount'] ?? null);
        $plateNumber = $this->requiredText($input, 'plate_number', 20, 'La plaque d’immatriculation est obligatoire.');
        if (!$this->records->categoryExists($categoryId)) {
            throw new InvalidArgumentException('La catégorie choisie est introuvable.');
        }
        if ($this->records->plateNumberExists($plateNumber, $exceptId)) {
            throw new InvalidArgumentException('Cette plaque d’immatriculation est déjà utilisée.');
        }
        $transmission = $this->enumValue(
            $input['transmission'] ?? null,
            ['manuelle', 'automatique'],
            'Choisissez une transmission valide.'
        );
        $fuel = $this->enumValue(
            $input['fuel'] ?? null,
            ['essence', 'diesel', 'hybride', 'électrique'],
            'Choisissez un carburant valide.'
        );
        $status = $this->enumValue(
            $input['status'] ?? 'disponible',
            ['disponible', 'maintenance', 'hors_service'],
            'Choisissez un statut valide.'
        );
        $airConditioning = $input['air_conditioning'] ?? null;
        if (!is_string($airConditioning) || !in_array($airConditioning, ['0', '1'], true)) {
            throw new InvalidArgumentException('Indiquez si le véhicule dispose de la climatisation.');
        }

        return [
            'category_id' => $categoryId,
            'brand' => $this->requiredText($input, 'brand', 100, 'La marque du véhicule est obligatoire.'),
            'model' => $this->requiredText($input, 'model', 120, 'Le modèle du véhicule est obligatoire.'),
            'year' => $this->integerRange($input['year'] ?? null, 1886, 2100, 'Saisissez une année valide.'),
            'seats' => $this->integerRange($input['seats'] ?? null, 1, 100, 'Saisissez un nombre de places valide.'),
            'transmission' => $transmission,
            'fuel' => $fuel,
            'doors' => $this->integerRange($input['doors'] ?? null, 1, 10, 'Saisissez un nombre de portes valide.'),
            'luggage' => $this->integerRange($input['luggage'] ?? null, 0, 100, 'Saisissez une capacité de bagages valide.'),
            'air_conditioning' => (int) $airConditioning,
            'price_per_day' => $pricePerDay,
            'deposit_amount' => $depositAmount,
            'image_path' => $this->optionalText($input, 'image_path', 500),
            'status' => $status,
            'plate_number' => $plateNumber,
            'description' => $this->optionalText($input, 'description', 2000),
        ];
    }

    private function orderData(array $input): array
    {
        $customerId = $this->positiveInteger($input['customer_id'] ?? null, 'Choisissez un client.');
        $pickupDate = $this->isoDate($input['pickup_date'] ?? null, 'Saisissez une date de départ valide.');
        $returnDate = $this->isoDate($input['return_date'] ?? null, 'Saisissez une date de retour valide.');
        if ($returnDate <= $pickupDate) {
            throw new InvalidArgumentException('La date de retour doit être postérieure à la date de départ.');
        }
        $productIds = $input['product_id'] ?? [];
        $quantities = $input['quantity'] ?? [];
        if (!is_array($productIds) || !is_array($quantities)) {
            throw new InvalidArgumentException('Les lignes de commande sont invalides.');
        }

        $lines = [];
        foreach ($productIds as $index => $productIdValue) {
            $quantityValue = $quantities[$index] ?? null;
            if (($productIdValue === '' || $productIdValue === null)
                && ($quantityValue === '' || $quantityValue === null)
            ) {
                continue;
            }
            $productId = $this->positiveInteger($productIdValue, 'Choisissez un produit pour chaque ligne.');
            $quantity = $this->positiveInteger($quantityValue, 'La quantité doit être un entier positif.');
            if ($quantity > 10000) {
                throw new InvalidArgumentException('La quantité maximale par ligne est de 10 000.');
            }
            $lines[$productId] = ($lines[$productId] ?? 0) + $quantity;
        }
        if ($lines === []) {
            throw new InvalidArgumentException('Ajoutez au moins un produit à la commande.');
        }

        $reference = 'VRM-' . gmdate('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));

        return [
            'customer_id' => $customerId,
            'reference' => $reference,
            'pickup_date' => $pickupDate,
            'return_date' => $returnDate,
            'pickup_location' => $this->requiredText($input, 'pickup_location', 250, 'Le lieu de départ est obligatoire.'),
            'return_location' => $this->requiredText($input, 'return_location', 250, 'Le lieu de retour est obligatoire.'),
            'lines' => array_map(
                static fn (int $productId, int $quantity): array => [
                    'product_id' => $productId,
                    'quantity' => $quantity,
                ],
                array_keys($lines),
                array_values($lines)
            ),
        ];
    }

    private function orderStatus(mixed $status): string
    {
        $allowed = ['en_attente', 'confirmee', 'en_cours', 'terminee', 'annulee'];
        if (!is_string($status) || !in_array($status, $allowed, true)) {
            throw new InvalidArgumentException('Choisissez un statut de commande valide.');
        }

        return $status;
    }

    private function requiredText(array $input, string $key, int $maxLength, string $message): string
    {
        $value = $input[$key] ?? null;
        if (!is_string($value)) {
            throw new InvalidArgumentException($message);
        }
        $value = trim($value);
        if ($value === '' || mb_strlen($value, 'UTF-8') > $maxLength) {
            throw new InvalidArgumentException($message);
        }

        return $value;
    }

    private function optionalText(array $input, string $key, int $maxLength): ?string
    {
        $value = $input[$key] ?? '';
        if (!is_string($value)) {
            throw new InvalidArgumentException('Un champ de formulaire est invalide.');
        }
        $value = trim($value);
        if (mb_strlen($value, 'UTF-8') > $maxLength) {
            throw new InvalidArgumentException('Un champ dépasse la longueur maximale autorisée.');
        }

        return $value === '' ? null : $value;
    }

    private function positiveInteger(mixed $value, string $message): int
    {
        $integer = filter_var($value, FILTER_VALIDATE_INT);
        if ($integer === false || $integer < 1) {
            throw new InvalidArgumentException($message);
        }

        return $integer;
    }

    private function priceCents(mixed $value): int
    {
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            throw new InvalidArgumentException('Saisissez un montant positif ou nul avec au plus deux décimales.');
        }
        $value = trim((string) $value);
        if (preg_match('/\A(?:0|[1-9][0-9]{0,7})(?:\.([0-9]{1,2}))?\z/', $value, $matches) !== 1) {
            throw new InvalidArgumentException('Saisissez un montant positif ou nul avec au plus deux décimales.');
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');

        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }

    private function enumValue(mixed $value, array $allowed, string $message): string
    {
        if (!is_string($value) || !in_array($value, $allowed, true)) {
            throw new InvalidArgumentException($message);
        }

        return $value;
    }

    private function integerRange(mixed $value, int $minimum, int $maximum, string $message): int
    {
        $integer = filter_var($value, FILTER_VALIDATE_INT);
        if ($integer === false || $integer < $minimum || $integer > $maximum) {
            throw new InvalidArgumentException($message);
        }

        return $integer;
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

    private function page(mixed $value): int
    {
        $page = filter_var($value, FILTER_VALIDATE_INT);

        return $page === false ? 1 : max(1, min(100000, $page));
    }
}
