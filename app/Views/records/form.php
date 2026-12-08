<?php
$values = $record;
$prefixes = ['customers' => '/clients', 'products' => '/produits', 'orders' => '/commandes'];
$action = $isNew
    ? $prefixes[$entity] . '/'
    : $prefixes[$entity] . '/' . (int) $recordId;
$statuses = ['pending' => 'En attente', 'confirmed' => 'Confirmée', 'processing' => 'En préparation', 'shipped' => 'Expédiée', 'delivered' => 'Livrée', 'cancelled' => 'Annulée'];
$displayEntity = ['customers' => 'client', 'products' => 'produit', 'orders' => 'commande'][$entity];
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
                    <label class="form-label" for="name">Nom du produit</label>
                    <input class="form-control" id="name" name="name" maxlength="120" required
                           value="<?= \Vroum\Support\View::escape($values['name'] ?? '') ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="sku">Référence</label>
                    <input class="form-control" id="sku" name="sku" maxlength="40" required
                           value="<?= \Vroum\Support\View::escape($values['sku'] ?? '') ?>">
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
                    <label class="form-label" for="price">Prix (€)</label>
                    <input class="form-control" id="price" name="price" type="number" min="0" step="0.01" required
                           value="<?= \Vroum\Support\View::escape(
                               $values['price'] ?? (isset($values['price_cents'])
                                   ? number_format((int) $values['price_cents'] / 100, 2, '.', '')
                                   : '')
                           ) ?>">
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
                <?php if (empty($customers) || empty($products)): ?>
                    <div class="alert alert-warning">Il faut au moins un client et un produit actif pour créer une commande.</div>
                <?php endif; ?>
                <form method="post" action="<?= $action ?>" class="row g-3">
                    <input type="hidden" name="_csrf" value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
                    <div class="col-md-6">
                        <label class="form-label" for="customer_id">Client</label>
                        <select class="form-select" id="customer_id" name="customer_id" required>
                            <option value="">Choisir un client</option>
                            <?php foreach ($customers as $customer): ?>
                                <option value="<?= (int) $customer['id'] ?>"
                                    <?= (string) ($values['customer_id'] ?? '') === (string) $customer['id'] ? 'selected' : '' ?>>
                                    <?= \Vroum\Support\View::escape($customer['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12"><h2 class="h5">Produits commandés</h2></div>
                    <?php for ($index = 0; $index < 3; $index++): ?>
                        <div class="col-md-8">
                            <label class="form-label" for="product_<?= $index ?>">Produit <?= $index + 1 ?></label>
                            <select class="form-select" id="product_<?= $index ?>" name="product_id[]">
                                <option value="">Aucun</option>
                                <?php foreach ($products as $product): ?>
                                    <option value="<?= (int) $product['id'] ?>"
                                        <?= (string) (($values['product_id'][$index] ?? '') === (string) $product['id']) ? 'selected' : '' ?>>
                                        <?= \Vroum\Support\View::escape($product['name']) ?> —
                                        <?= number_format((int) $product['price_cents'] / 100, 2, ',', ' ') ?> €
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="quantity_<?= $index ?>">Quantité</label>
                            <input class="form-control" id="quantity_<?= $index ?>" name="quantity[]" type="number"
                                   min="1" max="10000" value="<?= \Vroum\Support\View::escape($values['quantity'][$index] ?? '') ?>">
                        </div>
                    <?php endfor; ?>
                    <div class="col-12"><button class="btn btn-primary" type="submit"
                            <?= empty($customers) || empty($products) ? 'disabled' : '' ?>>Créer la commande</button>
                        <a class="btn btn-outline-secondary" href="/commandes">Annuler</a></div>
                </form>
            <?php else: ?>
                <form method="post" action="<?= $action ?>" class="row g-3">
                    <input type="hidden" name="_csrf" value="<?= \Vroum\Support\View::escape($csrfToken) ?>">
                    <p>Commande <?= \Vroum\Support\View::escape($record['reference'] ?? '') ?> ·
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
