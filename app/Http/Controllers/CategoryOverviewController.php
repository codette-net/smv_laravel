<?php

namespace App\Http\Controllers;

use App\Support\Categories\PublicCategoryOverview;
use Illuminate\Contracts\View\View;

class CategoryOverviewController extends Controller
{
    public function index(PublicCategoryOverview $overview): View
    {
        $categories = $overview->categories();
        $hasCategories = $categories['sectors']->isNotEmpty() || $categories['functionAreas']->isNotEmpty();

        return view('vacancies.categories.index', [
            ...$categories,
            'hasCategories' => $hasCategories,
        ]);
    }
}
