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
?>
<section class="card shadow-sm">
    <div class="card-body p-4">
        <h1 class="h3 mb-4"><?= \Vroum\Support\View::escape($title) ?></h1>
        <?php if (!empty($error)): ?>
            <?php $feedback = ['state' => 'error', 'message' => $error]; require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'feedback.php'; ?>
        <?php endif; ?>
        <?php if ($entity === 'customers'): ?>
            <form method="post" action="<?= $action ?>" class="row g-3">
                <input type="hidden" name="_csrf" value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
                <div class="col-md-6">
                    <label class="form-label" for="name">Nom du client</label>
                    <input class="form-control" id="name" name="name" maxlength="120" required
                           value="<?= \Vroum\Support\View::escape($values['name'] ?? '') ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="email">E-mail</label>
                    <input class="form-control" id="email" name="email" type="email" maxlength="254"
                           value="<?= \Vroum\Support\View::escape($values['email'] ?? '') ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="phone">Téléphone</label>
                    <input class="form-control" id="phone" name="phone" maxlength="40"
                           value="<?= \Vroum\Support\View::escape($values['phone'] ?? '') ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="address">Adresse</label>
                    <input class="form-control" id="address" name="address" maxlength="500"
                           value="<?= \Vroum\Support\View::escape($values['address'] ?? '') ?>">
                </div>
                <div class="col-12"><button class="btn btn-primary" type="submit">Enregistrer</button>
                    <a class="btn btn-outline-secondary" href="/clients">Annuler</a></div>
            </form>
        <?php elseif ($entity === 'products'): ?>
            <?php if (empty($categories)): ?>
                <div class="alert alert-warning">Aucune catégorie n’est configurée. Lancez le seed de démonstration ou ajoutez une catégorie en base.</div>
            <?php endif; ?>
            <form method="post" action="<?= $action ?>" class="row g-3">
                <input type="hidden" name="_csrf" value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
                <div class="col-md-6">
                    <label class="form-label" for="brand">Marque</label>
                    <input class="form-control" id="brand" name="brand" maxlength="100" required
                           value="<?= \Vroum\Support\View::escape($values['brand'] ?? '') ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="model">Modèle</label>
                    <input class="form-control" id="model" name="model" maxlength="120" required
                           value="<?= \Vroum\Support\View::escape($values['model'] ?? '') ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="category_id">Catégorie</label>
                    <select class="form-select" id="category_id" name="category_id" required>
                        <option value="">Choisir une catégorie</option>
                        <?php foreach ($categories as $category): ?>
                            <option value="<?= (int) $category['id'] ?>"
                                <?= (string) ($values['category_id'] ?? '') === (string) $category['id'] ? 'selected' : '' ?>>
                                <?= \Vroum\Support\View::escape($category['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="plate_number">Immatriculation</label>
                    <input class="form-control" id="plate_number" name="plate_number" maxlength="20" required
                           value="<?= \Vroum\Support\View::escape($values['plate_number'] ?? '') ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="year">Année</label>
                    <input class="form-control" id="year" name="year" type="number" min="1886" max="2100" required
                           value="<?= \Vroum\Support\View::escape($values['year'] ?? '') ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="seats">Places</label>
                    <input class="form-control" id="seats" name="seats" type="number" min="1" max="100" required
                           value="<?= \Vroum\Support\View::escape($values['seats'] ?? '') ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="doors">Portes</label>
                    <input class="form-control" id="doors" name="doors" type="number" min="1" max="10" required
                           value="<?= \Vroum\Support\View::escape($values['doors'] ?? '') ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="transmission">Transmission</label>
                    <select class="form-select" id="transmission" name="transmission" required>
                        <?php foreach (['manuelle' => 'Manuelle', 'automatique' => 'Automatique'] as $value => $label): ?>
                            <option value="<?= $value ?>" <?= ($values['transmission'] ?? '') === $value ? 'selected' : '' ?>>
                                <?= $label ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="fuel">Carburant</label>
                    <select class="form-select" id="fuel" name="fuel" required>
                        <?php foreach (['essence', 'diesel', 'hybride', 'électrique'] as $value): ?>
                            <option value="<?= \Vroum\Support\View::escape($value) ?>"
                                <?= ($values['fuel'] ?? '') === $value ? 'selected' : '' ?>>
                                <?= \Vroum\Support\View::escape(ucfirst($value)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="luggage">Bagages</label>
                    <input class="form-control" id="luggage" name="luggage" type="number" min="0" max="100" required
                           value="<?= \Vroum\Support\View::escape($values['luggage'] ?? '') ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="price_per_day">Prix par jour (€)</label>
                    <input class="form-control" id="price_per_day" name="price_per_day" type="number" min="0" step="0.01" required
                           value="<?= \Vroum\Support\View::escape(
                               is_string($values['price_per_day'] ?? null)
                                   ? $values['price_per_day']
                                   : (isset($values['price_per_day'])
                                       ? number_format((int) $values['price_per_day'] / 100, 2, '.', '')
                                       : '')
                           ) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="deposit_amount">Dépôt de garantie (€)</label>
                    <input class="form-control" id="deposit_amount" name="deposit_amount" type="number" min="0" step="0.01" required
                           value="<?= \Vroum\Support\View::escape(
                               is_string($values['deposit_amount'] ?? null)
                                   ? $values['deposit_amount']
                                   : (isset($values['deposit_amount'])
                                       ? number_format((int) $values['deposit_amount'] / 100, 2, '.', '')
                                       : '')
                           ) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="status">Statut</label>
                    <select class="form-select" id="status" name="status" required>
                        <?php foreach (['disponible' => 'Disponible', 'maintenance' => 'Maintenance', 'hors_service' => 'Hors service'] as $value => $label): ?>
                            <option value="<?= $value ?>" <?= ($values['status'] ?? 'disponible') === $value ? 'selected' : '' ?>>
                                <?= $label ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="image_path">Chemin de l’image</label>
                    <input class="form-control" id="image_path" name="image_path" maxlength="500"
                           value="<?= \Vroum\Support\View::escape($values['image_path'] ?? '') ?>">
                </div>
                <div class="col-md-6 form-check mt-5">
                    <input type="hidden" name="air_conditioning" value="0">
                    <input class="form-check-input" id="air_conditioning" name="air_conditioning" type="checkbox"
                           value="1" <?= (int) ($values['air_conditioning'] ?? 0) === 1 ? 'checked' : '' ?>>
                    <label class="form-check-label" for="air_conditioning">Climatisation</label>
                </div>
                <div class="col-12">
                    <label class="form-label" for="description">Description</label>
                    <textarea class="form-control" id="description" name="description" maxlength="2000" rows="3"><?= \Vroum\Support\View::escape($values['description'] ?? '') ?></textarea>
                </div>
                <div class="col-12"><button class="btn btn-primary" type="submit" <?= empty($categories) ? 'disabled' : '' ?>>Enregistrer</button>
                    <a class="btn btn-outline-secondary" href="/produits">Annuler</a></div>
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
                                        data-price-cents="<?= (int) $product['price_per_day'] ?>"
                                        data-deposit-cents="<?= (int) $product['deposit_amount'] ?>"
                                        <?= (string) ($values['product_id'][$index] ?? '') === (string) $product['id'] ? 'selected' : '' ?>>
                                        <?= \Vroum\Support\View::escape($product['brand'] . ' ' . $product['model']) ?> —
                                        <?= number_format((int) $product['price_per_day'] / 100, 2, ',', ' ') ?> € / jour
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
                                           data-price-cents="<?= (int) $rentalOption['price_cents'] ?>"
                                           data-billing-mode="<?= \Vroum\Support\View::escape($rentalOption['billing_mode']) ?>"
                                           data-option-name="<?= \Vroum\Support\View::escape($rentalOption['name']) ?>"
                                           <?= $optionChecked ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="option_<?= $index ?>_<?= $optionId ?>">
                                        <?= \Vroum\Support\View::escape($rentalOption['name']) ?> —
                                        <?= number_format((int) $rentalOption['price_cents'] / 100, 2, ',', ' ') ?> €<?= $billingText ?>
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
                        <section class="card bg-light" aria-labelledby="reservation-summary-title" aria-live="polite">
                            <div class="card-body">
                                <h2 class="h5" id="reservation-summary-title">Récapitulatif</h2>
                                <dl class="row mb-0">
                                    <dt class="col-sm-4">Durée</dt>
                                    <dd class="col-sm-8" id="summary-days">—</dd>
                                    <dt class="col-sm-4">Prix par jour</dt>
                                    <dd class="col-sm-8" id="summary-daily-price">0,00 €</dd>
                                    <dt class="col-sm-4">Options</dt>
                                    <dd class="col-sm-8" id="summary-options">Aucune</dd>
                                    <dt class="col-sm-4">Total estimé</dt>
                                    <dd class="col-sm-8 fw-semibold" id="summary-total">0,00 €</dd>
                                    <dt class="col-sm-4">Caution</dt>
                                    <dd class="col-sm-8" id="summary-deposit">0,00 €</dd>
                                </dl>
                            </div>
                        </section>
                    </div>
                    <div class="col-12">
                        <button class="btn btn-primary" type="submit" id="reservation-submit"
                            <?= $isDisabled ? 'disabled' : '' ?>>Créer une réservation</button>
                        <a class="btn btn-outline-secondary" href="/commandes">Annuler</a>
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
                        const formatter = new Intl.NumberFormat('fr-FR', {
                            style: 'currency',
                            currency: 'EUR'
                        });
                        const money = cents => formatter.format(cents / 100);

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
                                dailyPrice += Number(car.dataset.priceCents || 0);
                                deposit += Number(car.dataset.depositCents || 0);
                                form.querySelectorAll(`input[name="option_ids[${index}][]"]:checked`).forEach(option => {
                                    const price = Number(option.dataset.priceCents || 0);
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
                            const submit = document.getElementById('reservation-submit');
                            submit.disabled = true;
                            submit.textContent = 'Envoi en cours…';
                        });
                        updateSummary();
                    })();
                </script>
            <?php else: ?>
                <form method="post" action="<?= $action ?>" class="row g-3">
                    <input type="hidden" name="_csrf" value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
                    <p>Réservation <?= \Vroum\Support\View::escape($record['reference'] ?? '') ?> ·
                        <?= \Vroum\Support\View::escape($record['customer_name'] ?? '') ?></p>
                    <div class="col-md-6">
                        <label class="form-label" for="status">Statut</label>
                        <select class="form-select" id="status" name="status" required>
                            <?php foreach ($statuses as $key => $label): ?>
                                <option value="<?= $key ?>" <?= ($values['status'] ?? '') === $key ? 'selected' : '' ?>>
                                    <?= $label ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12"><button class="btn btn-primary" type="submit">Enregistrer</button>
                        <a class="btn btn-outline-secondary" href="/commandes">Annuler</a></div>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>
