<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Promotion;
use App\Models\Teacher;
use Illuminate\Http\Request;

class PromotionController extends Controller
{
    public function index()
    {
        if (!session('admin_logged_in')) {
            return redirect()->route('admin.login');
        }
        
        $promotions = Promotion::with('teacher')
            ->orderBy('applied_date', 'desc')
            ->paginate(15);
        
        return view('admin.promotions.index', compact('promotions'));
    }

    public function create()
    {
        if (!session('admin_logged_in')) {
            return redirect()->route('admin.login');
        }
        
        $teachers = Teacher::where('status', 'active')->orderBy('name')->get();
        
        return view('admin.promotions.create', compact('teachers'));
    }

    public function store(Request $request)
    {
        if (!session('admin_logged_in')) {
            return redirect()->route('admin.login');
        }
        
        $validated = $request->validate([
            'teacher_id' => 'required|exists:teachers,id',
            'current_position' => 'required|string|max:100',
            'proposed_position' => 'required|string|max:100',
            'credits_required' => 'required|numeric|min:0',
            'credits_achieved' => 'required|numeric|min:0',
            'applied_date' => 'required|date',
            'status' => 'required|in:pending,under_review,approved,rejected'
        ]);
        
        Promotion::create($validated);
        
        return redirect()->route('admin.promotions.index')->with('success', 'Promotion application created successfully!');
    }

    public function edit($id)
    {
        if (!session('admin_logged_in')) {
            return redirect()->route('admin.login');
        }
        
        $promotion = Promotion::findOrFail($id);
        $teachers = Teacher::where('status', 'active')->orderBy('name')->get();
        
        return view('admin.promotions.edit', compact('promotion', 'teachers'));
    }

    public function update(Request $request, $id)
    {
        if (!session('admin_logged_in')) {
            return redirect()->route('admin.login');
        }
        
        $promotion = Promotion::findOrFail($id);
        
        $validated = $request->validate([
            'teacher_id' => 'required|exists:teachers,id',
            'current_position' => 'required|string|max:100',
            'proposed_position' => 'required|string|max:100',
            'credits_required' => 'required|numeric|min:0',
            'credits_achieved' => 'required|numeric|min:0',
            'applied_date' => 'required|date',
            'status' => 'required|in:pending,under_review,approved,rejected'
        ]);
        
        $promotion->update($validated);
        
        return redirect()->route('admin.promotions.index')->with('success', 'Promotion application updated successfully!');
    }

    public function destroy($id)
    {
        if (!session('admin_logged_in')) {
            return redirect()->route('admin.login');
        }
        
        Promotion::findOrFail($id)->delete();
        
        return redirect()->route('admin.promotions.index')->with('success', 'Promotion application deleted successfully!');
    }
}