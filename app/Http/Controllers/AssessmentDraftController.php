<?php

namespace App\Http\Controllers;

use App\Http\Requests\Assessment\AssessmentDraftRequest;
use App\Services\Assessment\AssessmentDrafts;

/** Automatic drafts of unsent scores; reads come with the page workspace (`drafts` section). */
class AssessmentDraftController extends Controller
{
    public function __construct(private AssessmentDrafts $drafts) {}

    public function save(AssessmentDraftRequest $r)
    {
        $this->drafts->save($r->attributes->get('access_context'), $r->validated());

        return response()->noContent();
    }

    public function destroy(AssessmentDraftRequest $r)
    {
        $this->drafts->remove($r->attributes->get('access_context'), $r->validated());

        return response()->noContent();
    }
}
