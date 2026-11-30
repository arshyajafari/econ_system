<?php

namespace App\Http\Controllers\Api;

use App\Actions\PharmacyGiftDelivery\CreatePharmacyGiftDeliveryAction;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\PharmacyGiftDelivery\StorePharmacyGiftDeliveryRequest;
use App\Http\Resources\PharmacyGiftDeliveryResource;
use App\Models\PharmacyGiftDelivery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PharmacyGiftDeliveryController extends Controller
{
    private function authorizeGiftWorkflow(Request $request): void
    {
        abort_unless($request->user()?->hasAnyRole(['scientific visitor', 'admin']), 403);
        abort_unless($request->user()?->employee, 403, 'حساب کارمند برای کاربر فعلی تعریف نشده است.');
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorizeGiftWorkflow($request);

        $page = PharmacyGiftDelivery::query()
            ->with(['employee', 'customer', 'product'])
            ->where('employee_id', $request->user()->employee->id)
            ->orderByDesc('delivered_at')
            ->orderByDesc('id')
            ->paginate(min(max((int) $request->query('per_page', 20), 1), 100));

        return response()->json([
            'data' => PharmacyGiftDeliveryResource::collection($page->items()),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
                'per_page' => $page->perPage(),
            ],
        ]);
    }

    public function store(
        StorePharmacyGiftDeliveryRequest $request,
        CreatePharmacyGiftDeliveryAction $action
    ): JsonResponse {
        $this->authorizeGiftWorkflow($request);
        $delivery = $action->execute($request->validated(), $request->user());

        return response()->json(new PharmacyGiftDeliveryResource($delivery), 201);
    }
}
