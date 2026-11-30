<?php

use App\Models\AdminAuditLog;
use App\Models\ReportVersion;
use App\Models\RequestCandidate;
use App\Models\ScreeningRequest;
use App\Services\ReportSnapshot;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Fixtures;

beforeEach(function () {
    Storage::fake('local');

    Fixtures::seedPermissions();
    $this->admin = Fixtures::admin(['role' => 'super_admin']);

    $this->customerId = Fixtures::customer();
    $this->userId = Fixtures::customerUser($this->customerId);
    Fixtures::agreement($this->customerId, 'monthly');

    $countryId = Fixtures::country();
    $identityTypeId = Fixtures::identityType();
    $this->scopeTypeId = Fixtures::scopeType($countryId);

    $this->requestId = Fixtures::screeningRequest($this->customerId, $this->userId, ['status' => 'in_progress']);
    $this->candidateId = Fixtures::candidate($this->requestId, $identityTypeId);
    Fixtures::attachScope($this->candidateId, $this->scopeTypeId, ['status' => 'complete', 'completed_at' => now()]);

    $this->req = ScreeningRequest::find($this->requestId);
    $this->as = fn () => Fixtures::actingAs($this, $this->admin);
});

it('generates a full report as version 1 and flips status to complete', function () {
    ($this->as)()->post(route('requests.report.generate', [$this->req, $this->candidateId]), ['type' => 'full'])
        ->assertRedirect();

    $version = ReportVersion::where('screening_request_id', $this->requestId)->first();

    expect($version)->not->toBeNull()
        ->and($version->type)->toBe('full')
        ->and($version->version)->toBe(1)
        ->and($version->content_hash)->not->toBeEmpty()
        ->and($version->file_sha256)->not->toBeEmpty()
        ->and($version->generated_by_admin_id)->toBe($this->admin->id);

    // A full report moves the request forward.
    expect(ScreeningRequest::find($this->requestId)->status)->toBe('complete');

    Storage::disk('local')->assertExists($version->file_path);
});

/**
 * BUG (documented, not endorsed): the "no changes since last issue" guard is
 * defeated by generate()'s own side effect.
 *
 * ReportSnapshot::build() includes `request.status` in the hashed snapshot, and
 * issuing a `full` report mutates that status (in_progress -> complete ->
 * updated). So each of the first three clicks produces a genuinely different
 * content_hash and slips past the guard:
 *
 *   attempt 1  status in_progress  -> v1 created, status becomes complete
 *   attempt 2  status complete     -> v2 created, status becomes updated
 *   attempt 3  status updated      -> v3 created, status stays updated
 *   attempt 4  status updated      -> BLOCKED (hash finally stable)
 *
 * Business rule #7 in CLAUDE.md says re-issuing with no data change is blocked;
 * in practice an admin double-clicking Generate minted 2 extra immutable
 * "official" report versions.
 *
 * FIXED 2026-08-10: ReportSnapshot::hash() now fingerprints the snapshot with
 * `request.status` removed, so the workflow flip no longer reads as a content
 * change. The status is still kept in the stored snapshot.
 */
it('blocks an unchanged full report on the very next click', function () {
    ($this->as)()->post(route('requests.report.generate', [$this->req, $this->candidateId]), ['type' => 'full']);
    expect(ScreeningRequest::find($this->requestId)->status)->toBe('complete');

    // The status flip must NOT read as a content change any more.
    ($this->as)()->post(route('requests.report.generate', [$this->req, $this->candidateId]), ['type' => 'full'])
        ->assertSessionHasErrors('type');

    // ...and it stays blocked however many times it's clicked.
    ($this->as)()->post(route('requests.report.generate', [$this->req, $this->candidateId]), ['type' => 'full'])
        ->assertSessionHasErrors('type');

    expect(ReportVersion::where('screening_request_id', $this->requestId)->count())->toBe(1);

    // A rejected duplicate must not advance the workflow either.
    expect(ScreeningRequest::find($this->requestId)->status)->toBe('complete');
});

it('ignores the workflow status when fingerprinting, but keeps it in the snapshot', function () {
    ($this->as)()->post(route('requests.report.generate', [$this->req, $this->candidateId]), ['type' => 'full']);
    $version = ReportVersion::where('screening_request_id', $this->requestId)->firstOrFail();

    // Stored snapshot still records the status it was issued under...
    expect($version->snapshot['request']['status'])->toBe('in_progress');

    // ...but re-hashing the request now (status = 'complete') yields the same
    // fingerprint, which is exactly what makes the dedup guard reliable.
    $current = ReportSnapshot::build(ScreeningRequest::find($this->requestId), RequestCandidate::find($this->candidateId));
    expect($current['request']['status'])->toBe('complete')
        ->and(ReportSnapshot::hash($current))->toBe($version->content_hash);
});

it('blocks an unchanged prelim re-issue immediately', function () {
    // prelim does NOT flip request status, so its hash is stable and the
    // dedup guard behaves as documented.
    ($this->as)()->post(route('requests.report.generate', [$this->req, $this->candidateId]), ['type' => 'prelim']);

    ($this->as)()->post(route('requests.report.generate', [$this->req, $this->candidateId]), ['type' => 'prelim'])
        ->assertSessionHasErrors('type');

    expect(ReportVersion::where('screening_request_id', $this->requestId)->count())->toBe(1);
});

it('allows a new version once the underlying data changes', function () {
    ($this->as)()->post(route('requests.report.generate', [$this->req, $this->candidateId]), ['type' => 'full']);
    $first = ReportVersion::where('screening_request_id', $this->requestId)->first();

    // Mutate a finding so the snapshot hash changes.
    DB::table('candidate_scope_type')
        ->where('request_candidate_id', $this->candidateId)
        ->update(['findings' => json_encode(['result_type' => 'clean', 'risk_level' => 'low'])]);

    ($this->as)()->post(route('requests.report.generate', [$this->req, $this->candidateId]), ['type' => 'full']);

    $versions = ReportVersion::where('screening_request_id', $this->requestId)
        ->orderBy('version')->get();

    expect($versions)->toHaveCount(2)
        ->and($versions[1]->version)->toBe(2)
        ->and($versions[1]->content_hash)->not->toBe($first->content_hash);
});

it('does not move the request status for a prelim report', function () {
    ($this->as)()->post(route('requests.report.generate', [$this->req, $this->candidateId]), ['type' => 'prelim']);

    expect(ReportVersion::where('screening_request_id', $this->requestId)->first()->type)->toBe('prelim')
        // Only 'full' advances the workflow — prelim/basic are bookkeeping artefacts.
        ->and(ScreeningRequest::find($this->requestId)->status)->toBe('in_progress');
});

it('flips complete to updated when a full report is re-issued', function () {
    ($this->as)()->post(route('requests.report.generate', [$this->req, $this->candidateId]), ['type' => 'full']);
    expect(ScreeningRequest::find($this->requestId)->status)->toBe('complete');

    DB::table('candidate_scope_type')
        ->where('request_candidate_id', $this->candidateId)
        ->update(['findings' => json_encode(['result_type' => 'clean'])]);

    ($this->as)()->post(route('requests.report.generate', [$this->req, $this->candidateId]), ['type' => 'full']);
    expect(ScreeningRequest::find($this->requestId)->status)->toBe('updated');
});

it('numbers prelim and full versions independently', function () {
    ($this->as)()->post(route('requests.report.generate', [$this->req, $this->candidateId]), ['type' => 'prelim']);
    ($this->as)()->post(route('requests.report.generate', [$this->req, $this->candidateId]), ['type' => 'full']);

    $byType = ReportVersion::where('screening_request_id', $this->requestId)->get()->keyBy('type');

    expect($byType['prelim']->version)->toBe(1)
        ->and($byType['full']->version)->toBe(1);
});

it('serves a live preview without persisting a version', function () {
    ($this->as)()->get(route('requests.report.preview', [$this->req, $this->candidateId]))->assertOk();

    expect(ReportVersion::where('screening_request_id', $this->requestId)->count())->toBe(0);
});

it('audit-logs a report preview', function () {
    ($this->as)()->get(route('requests.report.preview', [$this->req, $this->candidateId]))->assertOk();

    $log = AdminAuditLog::where('action', 'report.previewed')->latest('id')->firstOrFail();
    expect($log->details)->toMatchArray(['request_id' => $this->requestId, 'candidate_id' => $this->candidateId])
        ->and($log->actor_admin_id)->toBe($this->admin->id);
});

it('escapes an unrecognised validation match term in the report template', function () {
    $academicScopeId = Fixtures::scopeType(Fixtures::country(), ['name' => 'Academic Qualification '.Fixtures::uniq()]);
    Fixtures::attachScope($this->candidateId, $academicScopeId, [
        'status' => 'complete',
        'findings' => json_encode(['credentials' => [[
            'institution' => 'Universiti Test',
            'validation' => [['aspect' => 'LEVEL', 'verified' => 'Degree', 'match' => '<b>injected</b>', 'risk' => 'low']],
        ]]]),
    ]);

    $request = ScreeningRequest::with(['customer', 'candidates.identityType', 'candidates.scopeTypes'])->find($this->requestId);
    $html = view('reports.screening', [
        'request' => $request,
        'reference' => $request->reference,
        'customer' => $request->customer,
        'candidates' => $request->candidates,
        'logoSrc' => '',
        'completionBasic' => null,
        'completionPrelim' => null,
        'completionFull' => null,
        'reportType' => null,
        'reportVersion' => null,
        'reportHash' => null,
    ])->render();

    expect($html)->toContain('&lt;B&gt;INJECTED&lt;/B&gt;')
        ->not->toContain('<B>INJECTED</B>');
});

it('blocks a viewer from previewing, viewing, downloading or generating reports', function () {
    ($this->as)()->post(route('requests.report.generate', [$this->req, $this->candidateId]), ['type' => 'full']);
    $version = ReportVersion::where('screening_request_id', $this->requestId)->firstOrFail();

    $viewer = Fixtures::admin(['role' => 'viewer']);

    Fixtures::actingAs($this, $viewer)->get(route('requests.report.preview', [$this->req, $this->candidateId]))->assertForbidden();
    Fixtures::actingAs($this, $viewer)->get(route('requests.report.view', [$this->req, $version]))->assertForbidden();
    Fixtures::actingAs($this, $viewer)->get(route('requests.report.download', [$this->req, $version]))->assertForbidden();
    Fixtures::actingAs($this, $viewer)
        ->post(route('requests.report.generate', [$this->req, $this->candidateId]), ['type' => 'full'])
        ->assertForbidden();

    expect(ReportVersion::where('screening_request_id', $this->requestId)->count())->toBe(1);
});

it('re-downloads the exact stored bytes of a version', function () {
    ($this->as)()->post(route('requests.report.generate', [$this->req, $this->candidateId]), ['type' => 'full']);
    $version = ReportVersion::where('screening_request_id', $this->requestId)->firstOrFail();

    $response = ($this->as)()->get(route('requests.report.download', [$this->req, $version]));
    $response->assertOk()->assertHeader('Content-Type', 'application/pdf');

    // download() returns the raw bytes, not a streamed response.
    expect(hash('sha256', $response->getContent()))->toBe($version->file_sha256);
});

it('tags each report to its candidate and completes the request only when all candidates have a full report', function () {
    // Add a second candidate to the same request.
    $identityTypeId = RequestCandidate::find($this->candidateId)->identity_type_id;
    $candidate2 = Fixtures::candidate($this->requestId, $identityTypeId);
    Fixtures::attachScope($candidate2, $this->scopeTypeId, ['status' => 'complete', 'completed_at' => now()]);

    // Full report for candidate 1 only — request must NOT complete yet.
    ($this->as)()->post(route('requests.report.generate', [$this->req, $this->candidateId]), ['type' => 'full'])
        ->assertRedirect();

    $v1 = ReportVersion::where('request_candidate_id', $this->candidateId)->firstOrFail();
    expect($v1->type)->toBe('full')
        ->and(ScreeningRequest::find($this->requestId)->status)->toBe('in_progress'); // candidate 2 still pending

    // Full report for candidate 2 — now every candidate has one, so it completes.
    ($this->as)()->post(route('requests.report.generate', [$this->req, $candidate2]), ['type' => 'full'])
        ->assertRedirect();

    expect(ReportVersion::where('request_candidate_id', $candidate2)->count())->toBe(1)
        ->and(ScreeningRequest::find($this->requestId)->status)->toBe('complete');

    // Versions are independently numbered per candidate (each is v1).
    expect($v1->version)->toBe(1)
        ->and(ReportVersion::where('request_candidate_id', $candidate2)->first()->version)->toBe(1);
});

/** Render the screening report template for the test request. */
function renderScreeningReport(int $requestId): string
{
    $request = ScreeningRequest::with(['customer', 'candidates.identityType', 'candidates.scopeTypes'])->find($requestId);

    return view('reports.screening', [
        'request' => $request,
        'reference' => $request->reference,
        'customer' => $request->customer,
        'candidates' => $request->candidates,
        'logoSrc' => '',
        'completionBasic' => null,
        'completionPrelim' => null,
        'completionFull' => null,
        'reportType' => null,
        'reportVersion' => null,
        'reportHash' => null,
    ])->render();
}

it('leaves the competency report out but keeps the master index when no education scope was chosen', function () {
    $html = renderScreeningReport($this->requestId);

    expect($html)->not->toContain('PROFESSIONAL COMPETENCY VALIDATION REPORT')
        ->not->toContain('ACADEMIC CREDENTIAL VERIFICATION')
        ->toContain('MASTER INDEX OF COMPETENCY');
});

it('includes the competency report when an education scope was chosen', function () {
    $academicScopeId = Fixtures::scopeType(Fixtures::country(), ['name' => 'Academic Qualification '.Fixtures::uniq()]);
    Fixtures::attachScope($this->candidateId, $academicScopeId, ['status' => 'in_progress']);

    $html = renderScreeningReport($this->requestId);

    expect($html)->toContain('PROFESSIONAL COMPETENCY VALIDATION REPORT')
        ->toContain('MASTER INDEX OF COMPETENCY');
});

it('hides the compliance risk heatmap', function () {
    expect(renderScreeningReport($this->requestId))->not->toContain('COMPLIANCE RISK HEATMAP');
});

it('prints what the candidate provided in the referee credibility table', function () {
    $refScopeId = Fixtures::scopeType(Fixtures::country(), ['name' => 'Two Reference Reviews '.Fixtures::uniq()]);
    Fixtures::attachScope($this->candidateId, $refScopeId, [
        'status' => 'complete',
        'findings' => json_encode(['referees' => [[
            'referee_name' => 'Ahmad bin Ali',
            'relationship' => 'Ex-Superior',
            'provided' => ['referee_name' => 'Ahmad Ali', 'relationship' => 'Former manager'],
        ]]]),
    ]);

    expect(renderScreeningReport($this->requestId))
        ->toContain('AHMAD ALI')
        ->toContain('FORMER MANAGER')
        ->toContain('AHMAD BIN ALI');
});

it('prints the candidate report number with the request number on the report', function () {
    DB::table('request_candidates')->where('id', $this->candidateId)->update(['report_number' => 'REP-2030-0412']);
    $request = ScreeningRequest::with(['customer', 'candidates.identityType', 'candidates.scopeTypes'])->find($this->requestId);

    $html = view('reports.screening', [
        'request' => $request,
        'reference' => $request->reference,
        'reportNumber' => 'REP-2030-0412',
        'customer' => $request->customer,
        'candidates' => $request->candidates,
        'logoSrc' => '',
        'completionBasic' => null,
        'completionPrelim' => null,
        'completionFull' => null,
        'reportType' => null,
        'reportVersion' => null,
        'reportHash' => null,
    ])->render();

    expect($html)->toContain('REP NO: REP-2030-0412')
        ->toContain('REQUEST NO</th>')
        ->toContain($request->reference);
});

it('names report downloads after the candidate report number', function () {
    DB::table('request_candidates')->where('id', $this->candidateId)->update(['report_number' => 'REP-2030-0413']);

    ($this->as)()->post(route('requests.report.generate', [$this->req, $this->candidateId]), ['type' => 'full']);
    $version = ReportVersion::where('screening_request_id', $this->requestId)->firstOrFail();

    $disposition = ($this->as)()->get(route('requests.report.download', [$this->req, $version]))
        ->assertOk()
        ->headers->get('Content-Disposition');

    expect($disposition)->toContain('NRH-Report-REP-2030-0413-')
        ->and($version->snapshot['candidates'][0]['report_number'])->toBe('REP-2030-0413');
});

it('shows the report number on the request and finds the request by it', function () {
    DB::table('request_candidates')->where('id', $this->candidateId)->update(['report_number' => 'REP-2030-0414']);

    ($this->as)()->get(route('requests.show', $this->req))
        ->assertOk()
        ->assertSee('REP-2030-0414');

    ($this->as)()->get(route('requests.index', ['search' => 'REP-2030-0414']))
        ->assertOk()
        ->assertSee($this->req->reference);
});
