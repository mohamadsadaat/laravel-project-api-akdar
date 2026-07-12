<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Specialty;
use App\Support\ApiData;
use Illuminate\Http\Request;

class SpecialtyController extends Controller
{
    public function index(Request $request)
    {
        $perPage = min((int) $request->integer('per_page', 15), 50);
        $specialties = Specialty::orderBy('name_ar')->paginate(max($perPage, 1))->withQueryString();

        return response()->json(ApiData::paginated($specialties, fn (Specialty $specialty) => [
            'id' => $specialty->id,
            'name_ar' => $specialty->name_ar,
            'description' => $specialty->description,
        ]));
    }
}
