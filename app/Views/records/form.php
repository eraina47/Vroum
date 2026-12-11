<?php
$values = $record;
$prefixes = ['customers' => '/clients', 'products' => '/produits', 'orders' => '/commandes'];
$action = $isNew
    ? $prefixes[$entity] . '/'
    : $prefixes[$entity] . '/' . (int) $recordId;
$statuses = ['en_attente' => 'En attente', 'confirmee' => 'Confirmée', 'en_cours' => 'En cours', 'terminee' => 'Terminée', 'annulee' => 'Annulée'];
$displayEntity = ['customers' => 'client', 'products' => 'véhicule', 'orders' => 'réservation'][$entity];
$fieldErrors = is_array($fieldErrors ?? null) ? $fieldErrors : [];
$fieldError = static fn (string $field): ?string => is_string($fieldErrors[$field] ?? null)
    ? $fieldErrors[$field]
    : null;
$invalid = static fn (string $field): string => $fieldError($field) !== null ? ' is-invalid' : '';
$aria = static fn (string $field): string => $fieldError($field) !== null
    ? ' aria-invalid="true" aria-describedby="' . $field . '_error"'
    : '';
$fieldFeedback = static function (string $field) use ($fieldError): void {
    $message = $fieldError($field);
    if ($message !== null) {
        echo '<div class="invalid-feedback d-block" id="' . $field . '_error" role="alert">'
            . \Vroum\Support\View::escape($message) . '</div>';
    }
};
$moneyValue = static fn (mixed $value): string => is_string($value)
    ? $value
    : (is_int($value) ? (string) $value : '');
$role = is_array($currentUser ?? null) ? ($currentUser['role'] ?? null) : null;
$isManager = \Vroum\Support\Permissions::canAccessAllRecords($role);
?>
<section class="card shadow-sm">
    <div class="card-body p-4">
        <h1 class="h3 mb-4"><?= \Vroum\Support\View::escape($title) ?></h1>
        <?php if (!empty($error) || $fieldErrors !== []): ?>
            <?php $feedback = [
                'state' => 'error',
                'message' => !empty($error) ? $error : 'Corrigez les champs signalés ci-dessous.',
            ]; require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'feedback.php'; ?>
        <?php endif; ?>
        <?php if ($entity === 'customers'): ?>
            <form method="post" action="<?= $action ?>" class="row g-3">
                <input type="hidden" name="_csrf" value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
                <div class="col-md-6">
                    <label class="form-label" for="name">Nom du client</label>
                    <input class="form-control<?= $invalid('name') ?>" id="name" name="name" maxlength="120" required<?= $aria('name') ?>
                           value="<?= \Vroum\Support\View::escape($values['name'] ?? '') ?>">
                    <?php $fieldFeedback('name'); ?>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="email">E-mail</label>
                    <input class="form-control<?= $invalid('email') ?>" id="email" name="email" type="email" maxlength="254"<?= $aria('email') ?>
                           value="<?= \Vroum\Support\View::escape($values['email'] ?? '') ?>">
                    <?php $fieldFeedback('email'); ?>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="phone">Téléphone</label>
                    <input class="form-control<?= $invalid('phone') ?>" id="phone" name="phone" maxlength="40"<?= $aria('phone') ?>
                           value="<?= \Vroum\Support\View::escape($values['phone'] ?? '') ?>">
                    <?php $fieldFeedback('phone'); ?>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="address">Adresse</label>
                    <input class="form-control<?= $invalid('address') ?>" id="address" name="address" maxlength="500"<?= $aria('address') ?>
                           value="<?= \Vroum\Support\View::escape($values['address'] ?? '') ?>">
                    <?php $fieldFeedback('address'); ?>
                </div>
                <div class="col-12"><button class="btn btn-primary" type="submit" data-loading="Enregistrement en cours…">Enregistrer</button>
                    <a class="btn btn-secondary" href="/clients">Annuler</a></div>
            </form>
        <?php elseif ($entity === 'products'): ?>
            <?php if (empty($categories)): ?>
                <div class="alert alert-warning">Aucune catégorie n’est configurée. Lancez le seed de démonstration ou ajoutez une catégorie en base.</div>
            <?php endif; ?>
            <?php
            $esc = static fn (mixed $value): string => \Vroum\Support\View::escape($value);
            $textInput = static function (string $col, string $id, string $label, string $attributes, mixed $value) use ($esc, $invalid, $aria, $fieldFeedback): void {
                echo '<div class="' . $col . '"><label class="form-label" for="' . $id . '">' . $label . '</label>'
                    . '<input class="form-control' . $invalid($id) . '" id="' . $id . '" name="' . $id . '" ' . $attributes
                    . $aria($id) . ' value="' . $esc($value) . '">';
                $fieldFeedback($id);
                echo '</div>';
            };
            $selectInput = static function (string $col, string $id, string $label, array $choices, mixed $selected, string $placeholder = '') use ($esc, $invalid, $aria, $fieldFeedback): void {
                echo '<div class="' . $col . '"><label class="form-label" for="' . $id . '">' . $label . '</label>'
                    . '<select class="form-select' . $invalid($id) . '" id="' . $id . '" name="' . $id . '" required' . $aria($id) . '>';
                if ($placeholder !== '') {
                    echo '<option value="">' . $esc($placeholder) . '</option>';
                }
                foreach ($choices as $value => $choiceLabel) {
                    echo '<option value="' . $esc($value) . '"' . ((string) $selected === (string) $value ? ' selected' : '') . '>'
                        . $esc($choiceLabel) . '</option>';
                }
                echo '</select>';
                $fieldFeedback($id);
                echo '</div>';
            };
            $categoryChoices = [];
            foreach ($categories ?? [] as $category) {
                $categoryChoices[(int) $category['id']] = $category['name'];
            }
            ?>
            <form method="post" action="<?= $action ?>" class="row g-3">
                <input type="hidden" name="_csrf" value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
                <?php
                $textInput('col-md-6', 'brand', 'Marque', 'maxlength="100" required', $values['brand'] ?? '');
                $textInput('col-md-6', 'model', 'Modèle', 'maxlength="120" required', $values['model'] ?? '');
                $selectInput('col-md-6', 'category_id', 'Catégorie', $categoryChoices, $values['category_id'] ?? '', 'Choisir une catégorie');
                $textInput('col-md-6', 'plate_number', 'Immatriculation', 'maxlength="20" required', $values['plate_number'] ?? '');
                $textInput('col-md-4', 'year', 'Année', 'type="number" min="1886" max="2100" required', $values['year'] ?? '');
                $textInput('col-md-4', 'seats', 'Places', 'type="number" min="1" max="100" required', $values['seats'] ?? '');
                $textInput('col-md-4', 'doors', 'Portes', 'type="number" min="1" max="10" required', $values['doors'] ?? '');
                $selectInput('col-md-4', 'transmission', 'Transmission', ['manuelle' => 'Manuelle', 'automatique' => 'Automatique'], $values['transmission'] ?? '');
                $selectInput('col-md-4', 'fuel', 'Carburant', ['essence' => 'Essence', 'diesel' => 'Diesel', 'hybride' => 'Hybride', 'électrique' => 'Électrique'], $values['fuel'] ?? '');
                $textInput('col-md-4', 'luggage', 'Bagages', 'type="number" min="0" max="100" required', $values['luggage'] ?? '');
                $textInput('col-md-4', 'price_per_day', 'Prix par jour (Ar)', 'type="number" min="0" step="1" required', $moneyValue($values['price_per_day'] ?? null));
                $textInput('col-md-4', 'deposit_amount', 'Dépôt de garantie (Ar)', 'type="number" min="0" step="1" required', $moneyValue($values['deposit_amount'] ?? null));
                $selectInput('col-md-4', 'status', 'Statut', ['disponible' => 'Disponible', 'maintenance' => 'Maintenance', 'hors_service' => 'Hors service'], $values['status'] ?? 'disponible');
                $textInput('col-md-6', 'image_path', 'Chemin de l’image', 'maxlength="500"', $values['image_path'] ?? '');
                ?>
                <div class="col-md-6 form-check mt-5">
                    <input type="hidden" name="air_conditioning" value="0">
                    <input class="form-check-input<?= $invalid('air_conditioning') ?>" id="air_conditioning" name="air_conditioning" type="checkbox"
                           value="1" <?= (int) ($values['air_conditioning'] ?? 0) === 1 ? 'checked' : '' ?><?= $aria('air_conditioning') ?>>
                    <label class="form-check-label" for="air_conditioning">Climatisation</label>
                    <?php $fieldFeedback('air_conditioning'); ?>
                </div>
                <div class="col-12">
                    <label class="form-label" for="description">Description</label>
                    <textarea class="form-control<?= $invalid('description') ?>" id="description" name="description" maxlength="2000" rows="3"<?= $aria('description') ?>><?= \Vroum\Support\View::escape($values['description'] ?? '') ?></textarea>
                    <?php $fieldFeedback('description'); ?>
                </div>
                <div class="col-12"><button class="btn btn-primary" type="submit" data-loading="Enregistrement en cours…" <?= empty($categories) ? 'disabled' : '' ?>>Enregistrer</button>
                    <a class="btn btn-secondary" href="<?= \Vroum\Support\View::escape($isNew ? '/produits' : '/produits/' . (int) $recordId) ?>">Annuler</a></div>
            </form>
        <?php else: ?>
            <?php if ($isNew): ?>
                <?php
                $hasCustomer = !empty($isSelfBooking)
                    ? is_array($customer ?? null)
                    : !empty($customers);
                $isDisabled = !$hasCustomer || empty($products);
                ?>
                <?php if ($isDisabled): ?>
                    <div class="alert alert-warning" role="status">
                        <?php if (!$hasCustomer): ?>
                            <?php if (!empty($isSelfBooking)): ?>
                                Aucune fiche client active n’est associée à votre compte.
                            <?php else: ?>
                                Il faut au moins un client pour créer une réservation.
                            <?php endif; ?>
                        <?php else: ?>
                            Aucune voiture disponible à sélectionner.
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <form method="post" action="<?= $action ?>" class="row g-3" id="reservation-form">
                    <input type="hidden" name="_csrf" value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
                    <input type="hidden" name="idempotency_key" value="<?= \Vroum\Support\View::escape($values['idempotency_key'] ?? '') ?>">
                    <div id="reservation-network-message" class="alert alert-warning d-none" role="alert" aria-live="assertive">
                        <span><?= \Vroum\Support\View::escape(t('network.retry')) ?></span>
                        <button type="button" class="btn btn-sm btn-outline-dark ms-2" id="reservation-retry"><?= \Vroum\Support\View::escape(t('network.retry_button')) ?></button>
                    </div>
                    <?php if (!empty($isSelfBooking)): ?>
                        <div class="col-12">
                            <p class="mb-0">
                                Réservation au nom de
                                <strong><?= \Vroum\Support\View::escape($customer['name'] ?? 'votre compte') ?></strong>.
                            </p>
                            <?php if ($fieldError('customer_id') !== null): ?>
                                <div class="invalid-feedback d-block" role="alert">
                                    <?= \Vroum\Support\View::escape($fieldError('customer_id')) ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="col-md-6">
                            <label class="form-label" for="customer_id">Client</label>
                            <select class="form-select<?= $fieldError('customer_id') !== null ? ' is-invalid' : '' ?>"
                                    id="customer_id" name="customer_id" required
                                    <?= $fieldError('customer_id') !== null ? 'aria-invalid="true"' : '' ?>>
                                <option value="">Choisir un client</option>
                                <?php foreach ($customers as $customerOption): ?>
                                    <option value="<?= (int) $customerOption['id'] ?>"
                                        <?= (string) ($values['customer_id'] ?? '') === (string) $customerOption['id'] ? 'selected' : '' ?>>
                                        <?= \Vroum\Support\View::escape($customerOption['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ($fieldError('customer_id') !== null): ?>
                                <div class="invalid-feedback">
                                    <?= \Vroum\Support\View::escape($fieldError('customer_id')) ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <div class="col-md-6">
                        <label class="form-label" for="pickup_date">Date de départ</label>
                        <input class="form-control<?= $fieldError('pickup_date') !== null ? ' is-invalid' : '' ?>"
                               id="pickup_date" name="pickup_date" type="date" required
                               min="<?= (new DateTimeImmutable('today', new DateTimeZone('UTC')))->format('Y-m-d') ?>"
                               <?= $fieldError('pickup_date') !== null ? 'aria-invalid="true"' : '' ?>
                               value="<?= \Vroum\Support\View::escape($values['pickup_date'] ?? '') ?>">
                        <?php if ($fieldError('pickup_date') !== null): ?>
                            <div class="invalid-feedback">
                                <?= \Vroum\Support\View::escape($fieldError('pickup_date')) ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="return_date">Date de retour</label>
                        <input class="form-control<?= $fieldError('return_date') !== null ? ' is-invalid' : '' ?>"
                               id="return_date" name="return_date" type="date" required
                               <?= $fieldError('return_date') !== null ? 'aria-invalid="true"' : '' ?>
                               value="<?= \Vroum\Support\View::escape($values['return_date'] ?? '') ?>">
                        <?php if ($fieldError('return_date') !== null): ?>
                            <div class="invalid-feedback">
                                <?= \Vroum\Support\View::escape($fieldError('return_date')) ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="pickup_location">Lieu de départ</label>
                        <input class="form-control<?= $fieldError('pickup_location') !== null ? ' is-invalid' : '' ?>"
                               id="pickup_location" name="pickup_location" maxlength="250" required
                               <?= $fieldError('pickup_location') !== null ? 'aria-invalid="true"' : '' ?>
                               value="<?= \Vroum\Support\View::escape($values['pickup_location'] ?? '') ?>">
                        <?php if ($fieldError('pickup_location') !== null): ?>
                            <div class="invalid-feedback">
                                <?= \Vroum\Support\View::escape($fieldError('pickup_location')) ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="return_location">Lieu de retour</label>
                        <input class="form-control<?= $fieldError('return_location') !== null ? ' is-invalid' : '' ?>"
                               id="return_location" name="return_location" maxlength="250" required
                               <?= $fieldError('return_location') !== null ? 'aria-invalid="true"' : '' ?>
                               value="<?= \Vroum\Support\View::escape($values['return_location'] ?? '') ?>">
                        <?php if ($fieldError('return_location') !== null): ?>
                            <div class="invalid-feedback">
                                <?= \Vroum\Support\View::escape($fieldError('return_location')) ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="col-12"><h2 class="h5">Voitures réservées</h2></div>
                    <?php for ($index = 0; $index < 3; $index++): ?>
                        <?php
                        $productField = 'product_id_' . $index;
                        $optionField = 'option_ids_' . $index;
                        $selectedOptionIds = $values['option_ids'][$index] ?? [];
                        $selectedOptionIds = is_array($selectedOptionIds) ? $selectedOptionIds : [];
                        ?>
                        <div class="col-12">
                            <label class="form-label" for="product_<?= $index ?>">
                                <?= $index === 0 ? 'Voiture' : 'Voiture ' . ($index + 1) ?>
                            </label>
                            <select class="form-select<?= $fieldError($productField) !== null ? ' is-invalid' : '' ?>"
                                    id="product_<?= $index ?>" name="product_id[]"
                                    <?= $fieldError($productField) !== null ? 'aria-invalid="true"' : '' ?>>
                                <option value="">Aucun</option>
                                <?php foreach ($products as $product): ?>
                                    <option value="<?= (int) $product['id'] ?>"
                                        data-price="<?= (int) $product['price_per_day'] ?>"
                                        data-deposit="<?= (int) $product['deposit_amount'] ?>"
                                        <?= (string) ($values['product_id'][$index] ?? '') === (string) $product['id'] ? 'selected' : '' ?>>
                                        <?= \Vroum\Support\View::escape($product['brand'] . ' ' . $product['model']) ?> —
                                        <?= \Vroum\Support\Money::format((int) $product['price_per_day']) ?> / jour
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ($fieldError($productField) !== null): ?>
                                <div class="invalid-feedback">
                                    <?= \Vroum\Support\View::escape($fieldError($productField)) ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        <fieldset class="col-12">
                            <legend class="col-form-label pt-0">Options pour cette voiture</legend>
                            <?php foreach ($rentalOptions as $rentalOption): ?>
                                <?php
                                $optionId = (int) $rentalOption['id'];
                                $optionChecked = in_array((string) $optionId, array_map('strval', $selectedOptionIds), true);
                                $billingText = $rentalOption['billing_mode'] === 'per_day'
                                    ? ' / jour'
                                    : ' forfaitaire';
                                ?>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" id="option_<?= $index ?>_<?= $optionId ?>"
                                           name="option_ids[<?= $index ?>][]" type="checkbox"
                                           value="<?= $optionId ?>"
                                           data-price="<?= (int) $rentalOption['price_ariary'] ?>"
                                           data-billing-mode="<?= \Vroum\Support\View::escape($rentalOption['billing_mode']) ?>"
                                           data-option-name="<?= \Vroum\Support\View::escape($rentalOption['name']) ?>"
                                           <?= $optionChecked ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="option_<?= $index ?>_<?= $optionId ?>">
                                        <?= \Vroum\Support\View::escape($rentalOption['name']) ?> —
                                        <?= \Vroum\Support\Money::format((int) $rentalOption['price_ariary']) ?><?= $billingText ?>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                            <?php if ($fieldError($optionField) !== null): ?>
                                <div class="invalid-feedback d-block" role="alert">
                                    <?= \Vroum\Support\View::escape($fieldError($optionField)) ?>
                                </div>
                            <?php endif; ?>
                        </fieldset>
                    <?php endfor; ?>
                    <div class="col-12">
                        <div class="alert alert-danger d-none" id="duplicate-car-error" role="alert">
                            Une voiture ne peut apparaître qu’une seule fois dans la réservation.
                        </div>
                    </div>
                    <div class="col-12">
                        <section class="card summary-card" aria-labelledby="reservation-summary-title" aria-live="polite">
                            <div class="card-body">
                                <h2 class="h5" id="reservation-summary-title">Récapitulatif</h2>
                                <dl class="row mb-0">
                                    <dt class="col-sm-4">Durée</dt>
                                    <dd class="col-sm-8" id="summary-days">—</dd>
                                    <dt class="col-sm-4">Prix par jour</dt>
                                    <dd class="col-sm-8" id="summary-daily-price">0 Ar</dd>
                                    <dt class="col-sm-4">Options</dt>
                                    <dd class="col-sm-8" id="summary-options">Aucune</dd>
                                    <dt class="col-sm-4">Total estimé</dt>
                                    <dd class="col-sm-8 fw-semibold" id="summary-total">0 Ar</dd>
                                    <dt class="col-sm-4">Caution</dt>
                                    <dd class="col-sm-8" id="summary-deposit">0 Ar</dd>
                                </dl>
                            </div>
                        </section>
                    </div>
                    <div class="col-12">
                        <button class="btn btn-primary" type="submit" data-loading="Réservation en cours…" id="reservation-submit"
                            <?= $isDisabled ? 'disabled' : '' ?>>Créer une réservation</button>
                        <a class="btn btn-secondary" href="/commandes">Annuler</a>
                    </div>
                </form>
                <script>
                    (() => {
                        const form = document.getElementById('reservation-form');
                        if (!form) return;

                        const pickup = document.getElementById('pickup_date');
                        const returned = document.getElementById('return_date');
                        const carSelects = [...form.querySelectorAll('select[name="product_id[]"]')];
                        const duplicateError = document.getElementById('duplicate-car-error');
                        const money = amount => `${String(amount).replace(/\B(?=(\d{3})+(?!\d))/g, ' ')} Ar`;

                        const updateSummary = () => {
                            let days = 0;
                            if (pickup.value && returned.value) {
                                const start = Date.parse(`${pickup.value}T00:00:00Z`);
                                const end = Date.parse(`${returned.value}T00:00:00Z`);
                                if (Number.isFinite(start) && Number.isFinite(end) && end > start) {
                                    days = Math.round((end - start) / 86400000);
                                }
                            }

                            let dailyPrice = 0;
                            let deposit = 0;
                            let optionsPerDay = 0;
                            let optionsFixed = 0;
                            const optionSummary = new Map();
                            const selectedCars = new Map();
                            carSelects.forEach((select, index) => {
                                if (!select.value) return;
                                selectedCars.set(select.value, (selectedCars.get(select.value) || 0) + 1);
                                const car = select.selectedOptions[0];
                                dailyPrice += Number(car.dataset.price || 0);
                                deposit += Number(car.dataset.deposit || 0);
                                form.querySelectorAll(`input[name="option_ids[${index}][]"]:checked`).forEach(option => {
                                    const price = Number(option.dataset.price || 0);
                                    const name = option.dataset.optionName;
                                    if (option.dataset.billingMode === 'per_day') {
                                        optionsPerDay += price;
                                        optionSummary.set(name, (optionSummary.get(name) || 0) + price * days);
                                    } else {
                                        optionsFixed += price;
                                        optionSummary.set(name, (optionSummary.get(name) || 0) + price);
                                    }
                                });
                            });

                            const hasDuplicate = [...selectedCars.values()].some(count => count > 1);
                            duplicateError.classList.toggle('d-none', !hasDuplicate);
                            document.getElementById('summary-days').textContent =
                                days > 0 ? `${days} jour${days === 1 ? '' : 's'}` : '—';
                            document.getElementById('summary-daily-price').textContent = money(dailyPrice);
                            const optionsElement = document.getElementById('summary-options');
                            optionsElement.replaceChildren();
                            if (optionSummary.size === 0) {
                                optionsElement.textContent = 'Aucune';
                            } else {
                                const list = document.createElement('ul');
                                list.className = 'mb-0';
                                optionSummary.forEach((amount, name) => {
                                    const item = document.createElement('li');
                                    item.textContent = `${name} : ${money(amount)}`;
                                    list.appendChild(item);
                                });
                                optionsElement.appendChild(list);
                            }
                            document.getElementById('summary-total').textContent =
                                money((dailyPrice + optionsPerDay) * days + optionsFixed);
                            document.getElementById('summary-deposit').textContent = money(deposit);
                        };

                        form.addEventListener('input', updateSummary);
                        form.addEventListener('change', updateSummary);
                        form.addEventListener('submit', event => {
                            const chosen = carSelects.map(select => select.value).filter(Boolean);
                            if (new Set(chosen).size !== chosen.length) {
                                event.preventDefault();
                                duplicateError.classList.remove('d-none');
                                duplicateError.scrollIntoView({ behavior: 'smooth', block: 'center' });
                                return;
                            }
                            // Le blocage du bouton pendant l’envoi est géré par vroum.js (tous les formulaires POST).
                        });
                        updateSummary();
                    })();
                </script>
            <?php else: ?>
                <?php
                $persistedStatus = (string) ($record['persisted_status'] ?? $record['status'] ?? '');
                $datesLocked = !in_array($persistedStatus, ['en_attente', 'confirmee'], true);
                $lockAttribute = $datesLocked ? ' readonly' : '';
                ?>
                <form method="post" action="<?= $action ?>" class="row g-3">
                    <input type="hidden" name="_csrf" value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
                    <div class="col-12">
                        <p class="mb-1">Réservation <strong><?= \Vroum\Support\View::escape($record['reference'] ?? '') ?></strong>
                            · <?= \Vroum\Support\View::escape($record['customer_name'] ?? '') ?></p>
                        <?php if (!empty($record['lines'])): ?>
                            <p class="mb-1 text-muted">Voitures :
                                <?= \Vroum\Support\View::escape(implode(', ', array_column($record['lines'], 'name'))) ?></p>
                        <?php endif; ?>
                        <p class="mb-0 text-muted">Total actuel :
                            <?= \Vroum\Support\Money::format((int) ($record['total_ariary'] ?? 0)) ?>
                            (recalculé à l’enregistrement si les dates changent).</p>
                    </div>
                    <?php if ($datesLocked): ?>
                        <div class="col-12">
                            <div class="alert alert-secondary mb-0" role="status">
                                Les dates et les lieux ne peuvent plus être modifiés pour une réservation
                                <?= \Vroum\Support\View::escape($statuses[$persistedStatus] ?? $persistedStatus) ?>.
                            </div>
                        </div>
                    <?php endif; ?>
                    <div class="col-md-6">
                        <label class="form-label" for="pickup_date">Date de départ</label>
                        <input class="form-control<?= $invalid('pickup_date') ?>" id="pickup_date" name="pickup_date"
                               type="date" required<?= $lockAttribute ?><?= $aria('pickup_date') ?>
                               value="<?= \Vroum\Support\View::escape($values['pickup_date'] ?? '') ?>">
                        <?php $fieldFeedback('pickup_date'); ?>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="return_date">Date de retour</label>
                        <input class="form-control<?= $invalid('return_date') ?>" id="return_date" name="return_date"
                               type="date" required<?= $lockAttribute ?><?= $aria('return_date') ?>
                               value="<?= \Vroum\Support\View::escape($values['return_date'] ?? '') ?>">
                        <?php $fieldFeedback('return_date'); ?>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="pickup_location">Lieu de départ</label>
                        <input class="form-control<?= $invalid('pickup_location') ?>" id="pickup_location" name="pickup_location"
                               maxlength="250" required<?= $lockAttribute ?><?= $aria('pickup_location') ?>
                               value="<?= \Vroum\Support\View::escape($values['pickup_location'] ?? '') ?>">
                        <?php $fieldFeedback('pickup_location'); ?>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="return_location">Lieu de retour</label>
                        <input class="form-control<?= $invalid('return_location') ?>" id="return_location" name="return_location"
                               maxlength="250" required<?= $lockAttribute ?><?= $aria('return_location') ?>
                               value="<?= \Vroum\Support\View::escape($values['return_location'] ?? '') ?>">
                        <?php $fieldFeedback('return_location'); ?>
                    </div>
                    <?php if ($isManager): ?>
                        <div class="col-md-6">
                            <label class="form-label" for="status">Statut</label>
                            <select class="form-select<?= $invalid('status') ?>" id="status" name="status" required<?= $aria('status') ?>>
                                <?php foreach (array_merge(
                                    [$persistedStatus],
                                    \Vroum\Support\OrderStatusRules::reachable($persistedStatus, $role)
                                ) as $key): ?>
                                    <option value="<?= \Vroum\Support\View::escape($key) ?>" <?= ($values['status'] ?? '') === $key ? 'selected' : '' ?>>
                                        <?= \Vroum\Support\View::escape($statuses[$key] ?? $key) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php $fieldFeedback('status'); ?>
                        </div>
                    <?php endif; ?>
                    <div class="col-12"><button class="btn btn-primary" type="submit" data-loading="Enregistrement en cours…">Enregistrer</button>
                        <a class="btn btn-secondary" href="<?= \Vroum\Support\View::escape('/commandes/' . (int) $recordId) ?>">Annuler</a></div>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>
