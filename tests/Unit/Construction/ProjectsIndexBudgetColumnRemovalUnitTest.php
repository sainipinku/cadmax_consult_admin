<?php

namespace Tests\Unit\Construction;

use Tests\TestCase;

class ProjectsIndexBudgetColumnRemovalUnitTest extends TestCase
{
    public function test_super_admin_project_register_table_excludes_budget_column(): void
    {
        $indexPath = resource_path('js/Pages/SuperAdmin/Construction/Projects/Index.jsx');
        $this->assertFileExists($indexPath);

        $code = file_get_contents($indexPath);

        $this->assertDoesNotMatchRegularExpression(
            '/<th[^>]*>\s*Budget\s*<\/th>/i',
            $code,
            'Project Register table header must not render the Budget column'
        );
        $this->assertStringNotContainsString(
            'project.latest_budget?.approved_amount',
            $code,
            'Project Register table rows must not render the Budget cell'
        );
        $this->assertStringNotContainsString(
            'function formatCurrency(',
            $code,
            'Unused formatCurrency helper should be removed cleanly from Projects/Index.jsx'
        );

        foreach (['Project', 'Stage', 'Dates', 'Workflow', 'Checklists', 'Actions'] as $expectedHeader) {
            $this->assertMatchesRegularExpression(
                '/<th[^>]*>\s*' . preg_quote($expectedHeader, '/') . '\s*<\/th>/i',
                $code,
                "Project Register table must retain [{$expectedHeader}] column"
            );
        }
    }
}
