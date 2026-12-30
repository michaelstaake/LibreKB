<?php

class Article extends Model
{
    protected $table = 'articles';
    
    public function getBySlug($slug)
    {
        return $this->findBy('slug', $slug);
    }
    
    public function getBySlugExcludingId($slug, $excludeId)
    {
        $sql = "SELECT * FROM {$this->table} WHERE slug = :slug AND id != :excludeId";
        return $this->fetchOne($sql, ['slug' => $slug, 'excludeId' => $excludeId]);
    }
    
    public function getEnabledBySlug($slug)
    {
        $sql = "SELECT * FROM {$this->table} WHERE slug = :slug AND status = 'enabled'";
        return $this->fetchOne($sql, ['slug' => $slug]);
    }
    
    public function getByCategoryId($categoryId)
    {
        $sql = "SELECT a.* FROM {$this->table} a
                INNER JOIN article_categories ac ON ac.article_id = a.id
                WHERE ac.category_id = :categoryId
                ORDER BY a.`order`+0 ASC, a.title ASC, a.id ASC";
        return $this->fetchAll($sql, ['categoryId' => $categoryId]);
    }
    
    public function getEnabledByCategoryId($categoryId)
    {
        $sql = "SELECT a.* FROM {$this->table} a
                INNER JOIN article_categories ac ON ac.article_id = a.id
                WHERE ac.category_id = :categoryId AND a.status = 'enabled'
                ORDER BY a.`order`+0 ASC, a.title ASC, a.id ASC";
        return $this->fetchAll($sql, ['categoryId' => $categoryId]);
    }
    
    public function countByCategoryId($categoryId)
    {
        $sql = "SELECT COUNT(*) FROM article_categories ac
                INNER JOIN {$this->table} a ON a.id = ac.article_id
                WHERE ac.category_id = :categoryId";
        $stmt = $this->query($sql, ['categoryId' => $categoryId]);
        return (int)$stmt->fetchColumn();
    }
    
    public function countEnabledByCategoryId($categoryId)
    {
        $sql = "SELECT COUNT(*) FROM article_categories ac
                INNER JOIN {$this->table} a ON a.id = ac.article_id
                WHERE ac.category_id = :categoryId AND a.status = 'enabled'";
        $stmt = $this->query($sql, ['categoryId' => $categoryId]);
        return (int)$stmt->fetchColumn();
    }

    /**
     * Category ids assigned to an article, primary first when it is assigned.
     */
    public function getCategoryIds($articleId)
    {
        $sql = "SELECT category_id FROM article_categories WHERE article_id = :articleId ORDER BY category_id ASC";
        $rows = $this->fetchAll($sql, ['articleId' => $articleId]);
        $ids = [];
        foreach ($rows as $row) {
            $ids[] = (int)$row['category_id'];
        }
        return $ids;
    }

    /**
     * Assigned category ids keyed by article id.
     */
    public function getCategoryIdsByArticle()
    {
        $sql = "SELECT article_id, category_id FROM article_categories ORDER BY article_id ASC, category_id ASC";
        $rows = $this->fetchAll($sql);
        $map = [];
        foreach ($rows as $row) {
            $articleId = (int)$row['article_id'];
            if (!isset($map[$articleId])) {
                $map[$articleId] = [];
            }
            $map[$articleId][] = (int)$row['category_id'];
        }
        return $map;
    }

    public function getAssignedCategoryIds($article)
    {
        $ids = $this->getCategoryIds($article['id']);
        if (empty($ids) && !empty($article['category']) && ctype_digit((string)$article['category'])) {
            $ids[] = (int)$article['category'];
        }
        return $ids;
    }

    /**
     * Replace every category assignment for an article.
     * The primary category is always included.
     */
    public function setCategories($articleId, $primaryId, array $categoryIds)
    {
        $articleId = (int)$articleId;
        $primaryId = (int)$primaryId;
        $ids = [];

        foreach ($categoryIds as $id) {
            $id = (int)$id;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }

        if ($primaryId > 0) {
            $ids[$primaryId] = $primaryId;
        }

        $this->execute("DELETE FROM article_categories WHERE article_id = :articleId", ['articleId' => $articleId]);

        foreach ($ids as $id) {
            $this->execute(
                "INSERT INTO article_categories (article_id, category_id) VALUES (:articleId, :categoryId)",
                ['articleId' => $articleId, 'categoryId' => $id]
            );
        }

        return true;
    }

    public function clearCategories($articleId)
    {
        return $this->execute(
            "DELETE FROM article_categories WHERE article_id = :articleId",
            ['articleId' => (int)$articleId]
        );
    }

    public function clearCategoryAssignments($categoryId)
    {
        return $this->execute(
            "DELETE FROM article_categories WHERE category_id = :categoryId",
            ['categoryId' => (int)$categoryId]
        );
    }

    /**
     * Prefer the primary category when it is public, otherwise the first
     * assigned category whose hierarchy is enabled.
     */
    public function firstPublicCategory($article, $categoryModel)
    {
        $ids = $this->getAssignedCategoryIds($article);
        $primaryId = (int)($article['category'] ?? 0);

        if ($primaryId > 0 && in_array($primaryId, $ids, true) && $categoryModel->isCategoryHierarchyEnabled($primaryId)) {
            return $categoryModel->find($primaryId);
        }

        foreach ($ids as $id) {
            if ($categoryModel->isCategoryHierarchyEnabled($id)) {
                $category = $categoryModel->find($id);
                if ($category) {
                    return $category;
                }
            }
        }

        return null;
    }

    public function getPublicCategories($article, $categoryModel)
    {
        $categories = [];
        foreach ($this->getAssignedCategoryIds($article) as $id) {
            if (!$categoryModel->isCategoryHierarchyEnabled($id)) {
                continue;
            }
            $category = $categoryModel->find($id);
            if ($category) {
                $categories[] = $category;
            }
        }
        return $categories;
    }
    
    public function search($query)
    {
        $searchTerm = "%{$query}%";
        $sql = "SELECT id, title, slug FROM {$this->table} WHERE (title LIKE :query OR content LIKE :query) AND status = 'enabled'";
        return $this->fetchAll($sql, ['query' => $searchTerm]);
    }

    /**
     * Enabled articles whose category is still public.
     * $disabledCategoryIds comes from Category::getAllDisabledCategoryIds().
     * Limit and offset are cast to integers and bounded here.
     */
    public function searchPublic($query, array $disabledCategoryIds, $limit, $offset)
    {
        $limit = (int)$limit;
        $offset = (int)$offset;
        if ($limit < 1 || $limit > 50 || $offset < 0) {
            return [];
        }

        list($where, $params) = $this->publicSearchWhere($query, $disabledCategoryIds);
        $sql = "SELECT a.id, a.title, a.slug, a.category
                FROM {$this->table} a
                WHERE {$where}
                ORDER BY a.title ASC
                LIMIT {$limit} OFFSET {$offset}";

        return $this->fetchAll($sql, $params);
    }

    public function countPublicSearch($query, array $disabledCategoryIds)
    {
        list($where, $params) = $this->publicSearchWhere($query, $disabledCategoryIds);
        $sql = "SELECT COUNT(*) FROM {$this->table} a
                WHERE {$where}";
        $stmt = $this->query($sql, $params);
        return (int)$stmt->fetchColumn();
    }

    private function publicSearchWhere($query, array $disabledCategoryIds)
    {
        $searchTerm = '%' . $this->escapeLike((string)$query) . '%';
        $params = [$searchTerm, $searchTerm];
        $exclude = '';

        $ids = [];
        foreach ($disabledCategoryIds as $id) {
            $id = (int)$id;
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        if (!empty($ids)) {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $exclude = " AND ac.category_id NOT IN ({$placeholders})";
            $params = array_merge($params, $ids);
        }

        $where = "(a.title LIKE ? ESCAPE '\\\\' OR a.content LIKE ? ESCAPE '\\\\') AND a.status = 'enabled'"
            . " AND EXISTS (
                    SELECT 1 FROM article_categories ac
                    INNER JOIN categories c ON c.id = ac.category_id
                    WHERE ac.article_id = a.id" . $exclude . "
                )";
        return [$where, $params];
    }

    private function escapeLike($value)
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
    
    public function getAllWithCategoryName()
    {
        $sql = "SELECT a.*, c.name as category_name 
                FROM {$this->table} a 
                LEFT JOIN categories c ON a.category = c.id 
                ORDER BY a.`order`+0 ASC, a.title ASC, a.id ASC";
        $articles = $this->fetchAll($sql);
        $assigned = $this->getCategoryIdsByArticle();

        foreach ($articles as &$article) {
            $articleId = (int)$article['id'];
            $article['category_ids'] = $assigned[$articleId] ?? [];
            if (empty($article['category_ids']) && !empty($article['category']) && ctype_digit((string)$article['category'])) {
                $article['category_ids'][] = (int)$article['category'];
            }
        }
        unset($article);

        return $articles;
    }
    
    public function getNextOrder($categoryId)
    {
        $sql = "SELECT MAX(a.`order`+0) as max_order
                FROM {$this->table} a
                INNER JOIN article_categories ac ON ac.article_id = a.id
                WHERE ac.category_id = :categoryId";
        $result = $this->fetchOne($sql, ['categoryId' => $categoryId]);
        return ($result['max_order'] ?? 0) + 1;
    }
    
    public function getNextNumber()
    {
        $sql = "SELECT MAX(number) as max_number FROM {$this->table}";
        $result = $this->fetchOne($sql);
        return ($result['max_number'] ?? 0) + 1;
    }
    
    public function countAll()
    {
        return $this->count();
    }
    
    public function countEnabled()
    {
        return $this->count('status = :status', ['status' => 'enabled']);
    }
}
