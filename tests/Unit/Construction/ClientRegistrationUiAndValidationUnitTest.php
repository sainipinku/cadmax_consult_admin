<?php

namespace Tests\Unit\Construction;

use PHPUnit\Framework\TestCase;

class ClientRegistrationUiAndValidationUnitTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = dirname(__DIR__, 3);
    }

    public function test_client_controller_requires_10_digit_phone_and_validates_optional_alternate_phone(): void
    {
        $controllerPath = $this->root . '/app/Http/Controllers/SuperAdmin/Construction/ClientController.php';
        $this->assertFileExists($controllerPath);

        $code = file_get_contents($controllerPath);

        $this->assertStringContainsString(
            "'phone' => ['required', 'string', 'digits:10']",
            $code,
            'ClientController must require a 10-digit primary phone number.'
        );
        $this->assertStringContainsString(
            "'alternate_phone' => ['nullable', 'string', 'digits:10']",
            $code,
            'ClientController must validate optional alternate_phone as 10 digits when provided.'
        );
        $this->assertStringContainsString(
            'validateClientPayload',
            $code,
            'ClientController should share validation rules between store and update without duplication.'
        );
        $this->assertStringContainsString(
            "'client_address' => ['nullable', 'string']",
            $code,
            'ClientController must validate the client address.'
        );
        $this->assertStringContainsString(
            "'gst_number' => ['exclude_unless:client_type,company', 'nullable', 'string', 'max:50']",
            $code,
            'ClientController must only accept GST numbers for company clients.'
        );
    }

    public function test_client_registration_ui_marks_optional_fields_validates_phone_and_fixes_table_right_space(): void
    {
        $viewPath = $this->root . '/resources/js/Pages/SuperAdmin/Construction/Clients/Index.jsx';
        $this->assertFileExists($viewPath);

        $code = file_get_contents($viewPath);

        // Optional indicators on optional fields
        $this->assertStringContainsString('FieldLabel', $code);
        $this->assertStringContainsString('Optional', $code);
        $this->assertStringContainsString('required={true}', $code);
        $this->assertStringContainsString('optional={true}', $code);

        // Phone validation on client form
        $this->assertStringContainsString('validateClientForm', $code);
        $this->assertStringContainsString('Phone number is required.', $code);
        $this->assertStringContainsString('Phone number must be exactly 10 digits.', $code);
        $this->assertStringContainsString('Alternate phone must be exactly 10 digits.', $code);
        $this->assertStringContainsString('name="client_address"', $code);
        $this->assertStringContainsString('label="Client Address"', $code);
        $this->assertStringContainsString('form.data.client_type === "company"', $code);
        $this->assertStringContainsString('function getClientPayload(data)', $code);
        $this->assertStringContainsString('const { gst_number, ...payload } = data;', $code);
        $this->assertStringNotContainsString('name="billing_address"', $code);
        $this->assertStringNotContainsString('name="site_address"', $code);
        $this->assertStringNotContainsString('name="notes"', $code);

        // Client Register table layout eliminates right empty gutter & matches UI system
        $this->assertStringContainsString('items-start', $code);
        $this->assertStringContainsString('text-right', $code);
        $this->assertStringContainsString('justify-end', $code);
        $this->assertStringContainsString('!bg-transparent !border-0 !rounded-none', $code);
        $this->assertStringContainsString('divide-y divide-slate-200', $code);
    }
}
