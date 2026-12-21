<?php

namespace App\Http\Controllers\Web;

use App\Contracts\RequestTypeServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\DeactivateRequestTypeRequest;
use App\Http\Requests\ReactivateRequestTypeRequest;
use App\Http\Requests\StoreRequestTypeRequest;
use App\Http\Requests\UpdateRequestTypeRequest;
use App\Models\RequestType;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class RequestTypeController extends Controller
{
    public function __construct(
        private RequestTypeServiceInterface $requestTypeService
    ) {}

    public function index(Request $request): View
    {
        $search = $request->string('search')->trim()->toString();

        return view('request-types.index', [
            'requestTypes' => $this->requestTypeService->getRequestTypes($search),
            'search' => $search,
        ]);
    }

    public function create(): View
    {
        return view('request-types.create');
    }

    public function store(StoreRequestTypeRequest $request): RedirectResponse
    {
        $this->requestTypeService->createRequestType($request->validated());

        return redirect()
            ->route('request-types.index')
            ->with('success', $this->systemMessageText('REQUEST_TYPE_CREATED'));
    }

    public function edit(RequestType $requestType): View
    {
        return view('request-types.edit', compact('requestType'));
    }

    public function update(
        UpdateRequestTypeRequest $request,
        RequestType $requestType
    ): RedirectResponse {
        $this->requestTypeService->updateRequestType(
            $requestType,
            $request->validated()
        );

        return redirect()
            ->route('request-types.index')
            ->with('success', $this->systemMessageText('REQUEST_TYPE_UPDATED'));
    }

    public function deactivate(
        DeactivateRequestTypeRequest $request,
        RequestType $requestType
    ): RedirectResponse {
        $this->requestTypeService->deactivateRequestType(
            $requestType,
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('request-types.index')
            ->with('success', $this->systemMessageText('REQUEST_TYPE_DEACTIVATED'));
    }

    public function reactivate(
        ReactivateRequestTypeRequest $request,
        RequestType $requestType
    ): RedirectResponse {
        $this->requestTypeService->reactivateRequestType(
            $requestType,
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('request-types.index')
            ->with('success', $this->systemMessageText('REQUEST_TYPE_REACTIVATED'));
    }
}