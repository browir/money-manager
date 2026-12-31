<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class DisciplineController extends Controller
{
    /** Tandai satu hari disiplin / tidak; null menghapus tandanya. */
    public function __invoke(Request $request)
    {
        $data = $request->validate([
            'day' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
            'disciplined' => ['present', 'nullable', 'boolean'],
        ]);

        $days = $request->user()->disciplineDays();
        $row = (clone $days)->whereDate('day', $data['day'])->first();

        if ($data['disciplined'] === null) {
            $row?->delete();
        } elseif ($row) {
            $row->update(['disciplined' => $data['disciplined']]);
        } else {
            $days->create($data);
        }

        return back();
    }
}
