<?php

namespace App\Http\Controllers\Api;

use App\Actions\PharmacyGiftDelivery\CreatePharmacyGiftDeliveryAction;
use App\Actions\PharmacyGiftDelivery\ReviewPharmacyGiftDeliveryAction;
use App\Enums\CustomerType;
use App\Exports\PharmacyGiftDeliveriesExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\PharmacyGiftDelivery\StorePharmacyGiftDeliveryRequest;
use App\Http\Resources\PharmacyGiftDeliveryResource;
use App\Models\Customer;
use App\Models\PharmacyGiftDelivery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class PharmacyGiftDeliveryController extends Controller
{
    private function authorizeGiftWorkflow(Request $request): void
    {
        abort_unless($request->user()?->employee, 403, 'حساب کارمند برای کاربر فعلی تعریف نشده است.');
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()?->hasRole('admin'), 403);
    }

    public function pharmacies(Request $request): JsonResponse
    {
        $this->authorizeGiftWorkflow($request);
        $search = trim((string) $request->query('search', ''));
        $pharmacies = Customer::query()
            ->where('type', CustomerType::PHARMACY->value)
            ->where('status', 'active')
            ->when($search !== '', fn ($query) => $query->search($search))
            ->orderBy('customer_name')
            ->limit(20)
            ->get(['public_id', 'code', 'customer_name', 'national_code', 'phone_number', 'telephone_number'])
            ->map(fn (Customer $customer) => [
                'id' => $customer->public_id,
                'code' => $customer->code,
                'customer_name' => $customer->customer_name,
                'national_code' => $customer->national_code,
                'phone_number' => $customer->phone_number,
                'telephone_number' => $customer->telephone_number,
            ]);
        return response()->json(['data' => $pharmacies]);
    }

    public function inventory(Request $request): JsonResponse
    {
        $this->authorizeGiftWorkflow($request);
        $items = \App\Models\ScientificVisitorInventory::query()
            ->with('product')
            ->where('employee_id', $request->user()->employee->id)
            ->get()
            ->filter(fn ($inventory) => $inventory->available_quantity > 0 && $inventory->product)
            ->map(fn ($inventory) => [
                'id' => $inventory->product->public_id,
                'code' => $inventory->product->code,
                'title' => $inventory->product->title,
                'available_quantity' => $inventory->available_quantity,
            ])
            ->values();
        return response()->json(['data' => $items]);
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorizeGiftWorkflow($request);
        $page = PharmacyGiftDelivery::query()
            ->with(['employee', 'customer', 'doctor', 'product', 'reviewer'])
            ->where('employee_id', $request->user()->employee->id)
            ->orderByDesc('created_at')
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

    public function pending(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);
        $page = PharmacyGiftDelivery::query()
            ->with(['employee', 'customer', 'doctor', 'product'])
            ->where('status', PharmacyGiftDelivery::STATUS_PENDING)
            ->orderBy('created_at')
            ->orderBy('id')
            ->paginate(min(max((int) $request->query('per_page', 50), 1), 100));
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


    public function export(Request $request)
    {
        $user = $request->user();
        $employeeId = null;
        if (!$user?->hasRole('admin')) {
            $this->authorizeGiftWorkflow($request);
            $employeeId = (int) $user->employee->id;
        }

        $filename = 'pharmacy-gift-deliveries-' . now('Asia/Tehran')->format('Ymd-His') . '.xlsx';
        return Excel::download(new PharmacyGiftDeliveriesExport($employeeId), $filename);
    }

    public function approve(Request $request, string $giftId, ReviewPharmacyGiftDeliveryAction $action): JsonResponse
    {
        $this->authorizeAdmin($request);
        $delivery = PharmacyGiftDelivery::query()->where('public_id', $giftId)->firstOrFail();
        return response()->json(new PharmacyGiftDeliveryResource(
            $action->approve($delivery, $request->user())
        ));
    }

    public function reject(Request $request, string $giftId, ReviewPharmacyGiftDeliveryAction $action): JsonResponse
    {
        $this->authorizeAdmin($request);
        $delivery = PharmacyGiftDelivery::query()->where('public_id', $giftId)->firstOrFail();
        $data = $request->validate(['review_note' => ['nullable', 'string', 'max:1000']]);
        return response()->json(new PharmacyGiftDeliveryResource(
            $action->reject($delivery, $request->user(), $data['review_note'] ?? null)
        ));
    }
}
