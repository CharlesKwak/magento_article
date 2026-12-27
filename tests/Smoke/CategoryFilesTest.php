<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class CategoryFilesTest extends TestCase
{
    public function testCategoryStackExists(): void
    {
        $root = dirname(__DIR__, 2) . '/app/code/ThirdParty/BlogArticle';
        foreach ([
            '/Model/Category.php',
            '/Model/CategoryRepository.php',
            '/Setup/Patch/Schema/AddCategorySupport.php',
            '/Setup/Patch/Data/AddDefaultCategory.php',
            '/Controller/Adminhtml/Category/Index.php',
            '/Api/CategoryRepositoryInterface.php',
            '/etc/schema.graphqls',
        ] as $rel) {
            $this->assertFileExists($root . $rel, 'Missing ' . $rel);
        }
    }
}
