<?php

namespace Tests\Feature\Isolation;

use App\Modules\Identity\Models\MembershipRole;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Isolation test 3 (architecture doc): two seeded tenants, A and B. For
 * every API route, a user of A calling with B's record ids gets 404, and
 * lists never include B's rows.
 */
class CrossTenantApiTest extends TestCase
{
    use CreatesCourses, CreatesTenants, RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    /** @var array<string, string> B's record id for each route parameter */
    private array $bIds;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = $this->academy('alpha');
        $this->b = $this->academy('bravo');

        $this->branch($this->a, ['name' => ['en' => 'A main']]);
        $bBranch = $this->branch($this->b, ['name' => ['en' => 'B-MARKER branch']]);
        $bOwner = $this->ownerOf($this->b);
        $bMembership = $this->membershipOf($this->b, $bOwner);
        $bAssignment = $this->inTenant($this->b, fn () => MembershipRole::query()->where('membership_id', $bMembership->id)->firstOrFail());

        $bCourse = $this->course($this->b, ['title' => 'B-MARKER course']);
        $this->enroll($this->b, $bCourse, $this->member($this->b, 'student'));

        $this->bIds = [
            'course' => $bCourse->id,
            'branch' => $bBranch->id,
            'membership' => $bMembership->id,
            'assignment' => $bAssignment->id,
        ];

        $this->token = $this->apiToken($this->a, $this->ownerOf($this->a));
    }

    public function test_every_api_route_with_a_record_id_returns_404_for_another_tenants_record(): void
    {
        $aMembership = $this->membershipOf($this->a, $this->ownerOf($this->a));
        $checked = 0;

        /** @var Route $route */
        foreach (RouteFacade::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/') || $route->parameterNames() === []) {
                continue;
            }

            foreach ($route->methods() as $method) {
                if ($method === 'HEAD') {
                    continue;
                }

                // Every parameter points at B, except that a nested route
                // also gets tried with A's own parent and B's child.
                $variants = [$this->bIds];
                if (count($route->parameterNames()) > 1) {
                    $variants[] = ['membership' => $aMembership->id] + $this->bIds;
                }

                foreach ($variants as $ids) {
                    $uri = preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => $ids[$m[1]] ?? abort(500, "No B id for {$m[1]}"), $route->uri());

                    $response = $this->withToken($this->token)->json($method, $this->host($this->a, '/'.$uri), [
                        'name' => ['en' => 'Overwritten'],
                        'role' => 'teacher',
                    ]);

                    $this->assertSame(404, $response->status(), "{$method} /{$uri} answered {$response->status()} for another academy's record.");
                    $checked++;
                }
            }
        }

        $this->assertGreaterThanOrEqual(10, $checked);
    }

    public function test_lists_never_include_another_tenants_rows(): void
    {
        $this->course($this->a, ['title' => 'A course']);

        foreach (['/api/v1/branches', '/api/v1/members', '/api/v1/roles', '/api/v1/audit-logs', '/api/v1/courses'] as $path) {
            $response = $this->withToken($this->token)->getJson($this->host($this->a, $path));

            $response->assertOk();
            $body = $response->getContent();
            $this->assertStringNotContainsString('B-MARKER', $body, "{$path} leaked another academy's data.");
            $this->assertStringNotContainsString($this->b->id, $body, "{$path} leaked another academy's id.");
            foreach ($this->bIds as $id) {
                $this->assertStringNotContainsString($id, $body, "{$path} leaked another academy's record id.");
            }
        }
    }

    public function test_ids_in_a_request_body_that_belong_to_another_tenant_are_not_found(): void
    {
        $aTeacher = $this->member($this->a, 'student');
        $aMembership = $this->membershipOf($this->a, $aTeacher);

        $this->withToken($this->token)
            ->postJson($this->host($this->a, "/api/v1/members/{$aMembership->id}/roles"), [
                'role' => 'branch_manager',
                'branch_id' => $this->bIds['branch'],
            ])
            ->assertNotFound();
    }
}
