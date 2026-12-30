<div class="mb-3">
    <label for="category" class="form-label">Primary category</label>
    <select class="form-select" id="category" name="category" required>
        <option value="">Select Category</option>
        <?php
            $selectedId = $selectedCategoryId ?? null;
            include VIEWS_PATH . '/admin/partials/category-options.php';
        ?>
    </select>
    <div class="form-text">Used for breadcrumbs. The article address stays /article/slug.</div>
</div>

<div class="mb-3">
    <span class="form-label d-block">Also list in</span>
    <div class="border rounded p-2 bg-white" style="max-height: 220px; overflow: auto;">
        <?php
            $checkedIds = [];
            foreach (($selectedCategoryIds ?? []) as $checkedId) {
                $checkedIds[(string)$checkedId] = true;
            }
        ?>
        <?php foreach ($categories as $categoryOption): ?>
            <?php $optionId = (int)$categoryOption['id']; ?>
            <div class="form-check">
                <input class="form-check-input" type="checkbox" name="categories[]" value="<?php echo $optionId; ?>" id="article-category-<?php echo $optionId; ?>"
                    <?php echo isset($checkedIds[(string)$optionId]) ? 'checked' : ''; ?>>
                <label class="form-check-label" for="article-category-<?php echo $optionId; ?>">
                    <?php echo str_repeat('— ', (int)$categoryOption['depth']) . htmlspecialchars($categoryOption['name']); ?>
                </label>
            </div>
        <?php endforeach; ?>
    </div>
    <div class="form-text">Optional. The article appears in every checked category, including the primary category.</div>
</div>
