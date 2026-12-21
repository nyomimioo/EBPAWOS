<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveRequestFormFieldRequest;
use App\Models\RequestFormField;
use App\Models\RequestFormSchemaVersion;
use App\Models\RequestType;
use App\Services\RequestFormSchemaService;
use App\Support\RequestForms\ComputedFieldCalculatorRegistry;
use App\Support\RequestForms\RequestFormFieldTypes;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class RequestFormSchemaController extends Controller
{
    public function __construct(
        private readonly RequestFormSchemaService $schemaService,
        private readonly ComputedFieldCalculatorRegistry $calculatorRegistry
    ) {}

    public function index(RequestType $requestType): View
    {
        return view('request-form-schemas.index', [
            'requestType' => $requestType,
            'versions' => $this->schemaService->versionsFor($requestType),
        ]);
    }

    public function storeDraft(Request $request, RequestType $requestType): RedirectResponse
    {
        $version = $this->schemaService->createDraft(
            $requestType,
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('request-types.form-schemas.show', [$requestType, $version])
            ->with('success', $this->systemMessageText('REQUEST_FORM_SCHEMA_DRAFT_CREATED', [
                'version' => $version->version_number,
            ]));
    }

    public function show(RequestType $requestType, RequestFormSchemaVersion $schemaVersion): View
    {
        $schemaVersion = $this->versionFor($requestType, $schemaVersion);
        $schemaVersion->load('fields.options', 'schema');

        return view('request-form-schemas.show', compact('requestType', 'schemaVersion'));
    }

    public function createField(RequestType $requestType, RequestFormSchemaVersion $schemaVersion): View
    {
        $schemaVersion = $this->versionFor($requestType, $schemaVersion);
        abort_unless($schemaVersion->isDraft(), 403, 'Published schema versions are immutable.');

        return view('request-form-schemas.fields.form', [
            'requestType' => $requestType,
            'schemaVersion' => $schemaVersion,
            'field' => null,
            'fieldTypes' => RequestFormFieldTypes::LABELS,
            'calculatorKeys' => $this->calculatorRegistry->availableKeys(),
            'dateFields' => $schemaVersion->fields()
                ->where('source', 'INPUT')
                ->where('field_type', 'date')
                ->orderBy('sort_order')
                ->get(['field_key', 'label']),
        ]);
    }

    public function editField(
        RequestType $requestType,
        RequestFormSchemaVersion $schemaVersion,
        RequestFormField $field
    ): View {
        $schemaVersion = $this->versionFor($requestType, $schemaVersion);
        abort_unless($schemaVersion->isDraft(), 403, 'Published schema versions are immutable.');
        $field = $schemaVersion->fields()->with('options')->findOrFail($field->id);

        return view('request-form-schemas.fields.form', [
            'requestType' => $requestType,
            'schemaVersion' => $schemaVersion,
            'field' => $field,
            'fieldTypes' => RequestFormFieldTypes::LABELS,
            'calculatorKeys' => $this->calculatorRegistry->availableKeys(),
            'dateFields' => $schemaVersion->fields()
                ->where('source', 'INPUT')
                ->where('field_type', 'date')
                ->orderBy('sort_order')
                ->get(['field_key', 'label']),
        ]);
    }

    public function storeField(
        SaveRequestFormFieldRequest $request,
        RequestType $requestType,
        RequestFormSchemaVersion $schemaVersion
    ): RedirectResponse {
        $schemaVersion = $this->versionFor($requestType, $schemaVersion);
        $this->schemaService->saveField(
            $schemaVersion,
            $request->validated(),
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('request-types.form-schemas.show', [$requestType, $schemaVersion])
            ->with('success', $this->systemMessageText('REQUEST_FORM_FIELD_SAVED'));
    }

    public function updateField(
        SaveRequestFormFieldRequest $request,
        RequestType $requestType,
        RequestFormSchemaVersion $schemaVersion,
        RequestFormField $field
    ): RedirectResponse {
        $schemaVersion = $this->versionFor($requestType, $schemaVersion);
        $field = $schemaVersion->fields()->findOrFail($field->id);
        $this->schemaService->saveField(
            $schemaVersion,
            $request->validated(),
            $request->user(),
            $request->ip(),
            $field
        );

        return redirect()
            ->route('request-types.form-schemas.show', [$requestType, $schemaVersion])
            ->with('success', $this->systemMessageText('REQUEST_FORM_FIELD_UPDATED'));
    }

    public function destroyField(
        Request $request,
        RequestType $requestType,
        RequestFormSchemaVersion $schemaVersion,
        RequestFormField $field
    ): RedirectResponse {
        $schemaVersion = $this->versionFor($requestType, $schemaVersion);
        $field = $schemaVersion->fields()->findOrFail($field->id);
        $this->schemaService->deleteField(
            $schemaVersion,
            $field,
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('request-types.form-schemas.show', [$requestType, $schemaVersion])
            ->with('success', $this->systemMessageText('REQUEST_FORM_FIELD_REMOVED'));
    }

    public function reorderFields(
        Request $request,
        RequestType $requestType,
        RequestFormSchemaVersion $schemaVersion
    ): RedirectResponse {
        $data = $request->validate([
            'field_ids' => ['required', 'array'],
            'field_ids.*' => ['required', 'integer', 'distinct'],
        ]);
        $schemaVersion = $this->versionFor($requestType, $schemaVersion);
        $this->schemaService->reorderFields(
            $schemaVersion,
            $data['field_ids'],
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('request-types.form-schemas.show', [$requestType, $schemaVersion])
            ->with('success', $this->systemMessageText('REQUEST_FORM_FIELD_ORDER_SAVED'));
    }

    public function preview(RequestType $requestType, RequestFormSchemaVersion $schemaVersion): View
    {
        $schemaVersion = $this->versionFor($requestType, $schemaVersion);
        $schemaVersion->load('fields.options');

        return view('request-form-schemas.preview', compact('requestType', 'schemaVersion'));
    }

    public function publish(
        Request $request,
        RequestType $requestType,
        RequestFormSchemaVersion $schemaVersion
    ): RedirectResponse {
        $schemaVersion = $this->versionFor($requestType, $schemaVersion);
        $this->schemaService->publish(
            $schemaVersion,
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('request-types.form-schemas.show', [$requestType, $schemaVersion])
            ->with('success', $this->systemMessageText('REQUEST_FORM_SCHEMA_PUBLISHED', [
                'version' => $schemaVersion->version_number,
            ]));
    }

    private function versionFor(
        RequestType $requestType,
        RequestFormSchemaVersion $schemaVersion
    ): RequestFormSchemaVersion {
        return $requestType->formSchema()
            ->firstOrFail()
            ->versions()
            ->findOrFail($schemaVersion->id);
    }
}
