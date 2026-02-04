<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TrainingProgram;
use Illuminate\Http\Request;

class TrainingProgramController extends Controller
{
    public function index()
    {
        if (!session('admin_logged_in')) {
            return redirect()->route('admin.login');
        }
        
        $programs = TrainingProgram::withCount('enrollments')
            ->orderBy('start_date', 'desc')
            ->paginate(12);
        
        return view('admin.training-programs.index', compact('programs'));
    }

    public function create()
    {
        if (!session('admin_logged_in')) {
            return redirect()->route('admin.login');
        }
        
        return view('admin.training-programs.create');
    }

    public function store(Request $request)
    {
        if (!session('admin_logged_in')) {
            return redirect()->route('admin.login');
        }
        
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'required|string',
            'category' => 'required|string|max:100',
            'duration_hours' => 'required|integer|min:1',
            'credit_hours' => 'required|numeric|min:0',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after:start_date',
            'venue' => 'required|string|max:255',
            'trainer_name' => 'required|string|max:255',
            'max_participants' => 'required|integer|min:1',
            'status' => 'required|in:scheduled,active,completed,cancelled'
        ]);
        
        TrainingProgram::create($validated);
        
        return redirect()->route('admin.training-programs.index')->with('success', 'Training program created successfully!');
    }

    public function show($id)
    {
        if (!session('admin_logged_in')) {
            return redirect()->route('admin.login');
        }
        
        $program = TrainingProgram::with('enrollments.teacher')->findOrFail($id);
        
        return view('admin.training-programs.show', compact('program'));
    }

    public function edit($id)
    {
        if (!session('admin_logged_in')) {
            return redirect()->route('admin.login');
        }
        
        $program = TrainingProgram::findOrFail($id);
        return view('admin.training-programs.edit', compact('program'));
    }

    public function update(Request $request, $id)
    {
        if (!session('admin_logged_in')) {
            return redirect()->route('admin.login');
        }
        
        $program = TrainingProgram::findOrFail($id);
        
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'required|string',
            'category' => 'required|string|max:100',
            'duration_hours' => 'required|integer|min:1',
            'credit_hours' => 'required|numeric|min:0',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after:start_date',
            'venue' => 'required|string|max:255',
            'trainer_name' => 'required|string|max:255',
            'max_participants' => 'required|integer|min:1',
            'status' => 'required|in:scheduled,active,completed,cancelled'
        ]);
        
        $program->update($validated);
        
        return redirect()->route('admin.training-programs.index')->with('success', 'Training program updated successfully!');
    }

    public function destroy($id)
    {
        if (!session('admin_logged_in')) {
            return redirect()->route('admin.login');
        }
        
        TrainingProgram::findOrFail($id)->delete();
        
        return redirect()->route('admin.training-programs.index')->with('success', 'Training program deleted successfully!');
    }
}