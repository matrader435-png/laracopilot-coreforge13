<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Credit;
use App\Models\Teacher;
use App\Models\TrainingProgram;
use Illuminate\Http\Request;

class CreditController extends Controller
{
    public function index()
    {
        if (!session('admin_logged_in')) {
            return redirect()->route('admin.login');
        }
        
        $credits = Credit::with(['teacher', 'trainingProgram'])
            ->orderBy('awarded_date', 'desc')
            ->paginate(15);
        
        return view('admin.credits.index', compact('credits'));
    }

    public function create()
    {
        if (!session('admin_logged_in')) {
            return redirect()->route('admin.login');
        }
        
        $teachers = Teacher::where('status', 'active')->orderBy('name')->get();
        $programs = TrainingProgram::where('status', 'completed')->orderBy('title')->get();
        
        return view('admin.credits.create', compact('teachers', 'programs'));
    }

    public function store(Request $request)
    {
        if (!session('admin_logged_in')) {
            return redirect()->route('admin.login');
        }
        
        $validated = $request->validate([
            'teacher_id' => 'required|exists:teachers,id',
            'training_program_id' => 'required|exists:training_programs,id',
            'credits_earned' => 'required|numeric|min:0',
            'awarded_date' => 'required|date',
            'status' => 'required|in:pending,approved,rejected'
        ]);
        
        Credit::create($validated);
        
        return redirect()->route('admin.credits.index')->with('success', 'Credit record created successfully!');
    }

    public function edit($id)
    {
        if (!session('admin_logged_in')) {
            return redirect()->route('admin.login');
        }
        
        $credit = Credit::findOrFail($id);
        $teachers = Teacher::where('status', 'active')->orderBy('name')->get();
        $programs = TrainingProgram::where('status', 'completed')->orderBy('title')->get();
        
        return view('admin.credits.edit', compact('credit', 'teachers', 'programs'));
    }

    public function update(Request $request, $id)
    {
        if (!session('admin_logged_in')) {
            return redirect()->route('admin.login');
        }
        
        $credit = Credit::findOrFail($id);
        
        $validated = $request->validate([
            'teacher_id' => 'required|exists:teachers,id',
            'training_program_id' => 'required|exists:training_programs,id',
            'credits_earned' => 'required|numeric|min:0',
            'awarded_date' => 'required|date',
            'status' => 'required|in:pending,approved,rejected'
        ]);
        
        $credit->update($validated);
        
        return redirect()->route('admin.credits.index')->with('success', 'Credit record updated successfully!');
    }

    public function destroy($id)
    {
        if (!session('admin_logged_in')) {
            return redirect()->route('admin.login');
        }
        
        Credit::findOrFail($id)->delete();
        
        return redirect()->route('admin.credits.index')->with('success', 'Credit record deleted successfully!');
    }
}