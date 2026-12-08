<?php
/**
 * REUSABLE ITEM FIELDS (admin edit form)
 *
 * Included inside admin_dashboard.php with:
 *   $formItem          = the bag being edited
 *   $productCategories = ['handbags' => 'Handbags', ...]
 */
$formItem = $formItem ?? [];
$fieldValue = static function (string $key) use ($formItem): string {
    return htmlspecialchars((string) ($formItem[$key] ?? ''), ENT_QUOTES, 'UTF-8');
};
$currentCategory = (string) ($formItem['category'] ?? 'handbags');
?>
<label>Item name
    <input type="text" name="name" value="<?= $fieldValue('name') ?>" maxlength="120" required>
</label>

<label>Category
    <select name="category" required>
        <?php foreach ($productCategories as $catKey => $catLabel): ?>
            <option value="<?= htmlspecialchars($catKey, ENT_QUOTES, 'UTF-8') ?>"
                <?= $currentCategory === $catKey ? 'selected' : '' ?>>
                <?= htmlspecialchars($catLabel, ENT_QUOTES, 'UTF-8') ?>
            </option>
        <?php endforeach; ?>
    </select>
</label>

<label>Price (₱)
    <input type="number" name="price" value="<?= $fieldValue('price') ?>" min="1" step="0.01" required>
</label>

<label>Photo file name
    <input type="text" name="image" value="<?= $fieldValue('image') ?>" maxlength="190"
           placeholder="Moira_Pink.jpg" required>
</label>

<label>Tag (optional)
    <input type="text" name="tag" value="<?= $fieldValue('tag') ?>" maxlength="40"
           placeholder="New Arrival">
</label>

<label>Dimensions (optional)
    <input type="text" name="dimensions" value="<?= $fieldValue('dimensions') ?>" maxlength="60"
           placeholder="9.5&quot; × 7&quot; × 3.5&quot;">
</label>

<label>Material (optional)
    <input type="text" name="material" value="<?= $fieldValue('material') ?>" maxlength="120"
           placeholder="Marikina Synthetic Leather">
</label>

<label>Description (optional)
    <textarea name="description" rows="3" maxlength="500"
              placeholder="Short description shown in the quick view."><?= $fieldValue('description') ?></textarea>
</label>
