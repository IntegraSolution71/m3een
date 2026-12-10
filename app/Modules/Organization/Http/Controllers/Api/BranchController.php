<?php

namespace App\Modules\Organization\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Identity\Authorization\ResourceScope;
use App\Modules\Organization\Models\Branch;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Branches (permission branches.manage). Owners and academy admins manage
 * all branches; a branch manager only the branches they are assigned to.
 */
class BranchController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly Authorizer $authorizer,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('branches.manage');
        $branchIds = $this->authorizer->branchIds($this->context->membershipFor($request->user()->id), 'branches.manage');

        $branches = Branch::query()
            ->when($branchIds !== null, fn ($q) => $q->whereIn('id', $branchIds))
            ->orderBy('created_at')
            ->get();

        return response()->json(['data' => $branches->map(fn (Branch $b) => $this->present($b))]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($this->authorizer->allowsEverywhere($this->context->membershipFor($request->user()->id), 'branches.manage'), 403);

        $branch = Branch::query()->create($this->validated($request));

        return response()->json(['data' => $this->present($branch)], 201);
    }

    public function show(Branch $branch): JsonResponse
    {
        $this->authorize('branches.manage', ResourceScope::branch($branch->id));

        return response()->json(['data' => $this->present($branch)]);
    }

    public function update(Request $request, Branch $branch): JsonResponse
    {
        $this->authorize('branches.manage', ResourceScope::branch($branch->id));

        $branch->update($this->validated($request, partial: true));

        return response()->json(['data' => $this->present($branch)]);
    }

    public function destroy(Request $request, Branch $branch): Response
    {
        abort_unless($this->authorizer->allowsEverywhere($this->context->membershipFor($request->user()->id), 'branches.manage'), 403);

        $branch->delete();

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $partial = false): array
    {
        $rules = [
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
        ];

        // A partial update that leaves the name alone must not trip the
        // "Arabic or English name" rule.
        if (! $partial || $request->has('name')) {
            $rules += [
                'name' => ['required', 'array'],
                'name.ar' => ['nullable', 'string', 'max:120', 'required_without:name.en'],
                'name.en' => ['nullable', 'string', 'max:120', 'required_without:name.ar'],
            ];
        }

        return $request->validate($rules);
    }

    /** @return array<string, mixed> */
    private function present(Branch $branch): array
    {
        return $branch->only(['id', 'name', 'address', 'phone', 'manager_membership_id']);
    }
}
