<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Teacher;
use Illuminate\Http\Request;

class TeacherController extends Controller
{
    public function index()
    {
        if (!session('admin_logged_in')) {
            return redirect()->route('admin.login');
        }
        
        $teachers = Teacher::withCount(['enrollments', 'credits', 'promotions'])
            ->withSum('credits', 'credits_earned')
            ->orderBy('created_at', 'desc')
            ->paginate(15);
        
        return view('admin.teachers.index', compact('teachers'));
    }

    public function create()
    {
        if (!session('admin_logged_in')) {
            return redirect()->route('admin.login');
        }
        
        return view('admin.teachers.create');
    }

    public function store(Request $request)
    {
        if (!session('admin_logged_in')) {
            return redirect()->route('admin.login');
        }
        
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:teachers,email',
            'phone' => 'required|string|max:20',
            'employee_id' => 'required|string|unique:teachers,employee_id',
            'designation' => 'required|string|max:100',
            'department' => 'required|string|max:100',
            'qualification' => 'required|string|max:100',
            'specialization' => 'nullable|string|max:100',
            'joining_date' => 'required|date',
            'status' => 'required|in:active,inactive,on_leave'
        ]);
        
        Teacher::create($validated);
        
        return redirect()->route('admin.teachers.index')->with('success', 'Teacher registered successfully!');
    }

    public function show($id)
    {
        if (!session('admin_logged_in')) {
            return redirect()->route('admin.login');
        }
        
        $teacher = Teacher::with(['enrollments.trainingProgram', 'credits', 'promotions'])
            ->withSum('credits', 'credits_earned')
            ->findOrFail($id);
        
        return view('admin.teachers.show', compact('teacher'));
    }

    public function edit($id)
    {
        if (!session('admin_logged_in')) {
            return redirect()->route('admin.login');
        }
        
        $teacher = Teacher::findOrFail($id);
        return view('admin.teachers.edit', compact('teacher'));
    }

    public function update(Request $request, $id)
    {
        if (!session('admin_logged_in')) {
            return redirect()->route('admin.login');
        }
        
        $teacher = Teacher::findOrFail($id);
        
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:teachers,email,' . $id,
            'phone' => 'required|string|max:20',
            'employee_id' => 'required|string|unique:teachers,employee_id,' . $id,
            'designation' => 'required|string|max:100',
            'department' => 'required|string|max:100',
            'qualification' => 'required|string|max:100',
            'specialization' => 'nullable|string|max:100',
            'joining_date' => 'required|date',
            'status' => 'required|in:active,inactive,on_leave'
        ]);
        
        $teacher->update($validated);
        
        return redirect()->route('admin.teachers.index')->with('success', 'Teacher information updated successfully!');
    }

    public function destroy($id)
    {
        if (!session('admin_logged_in')) {
            return redirect()->route('admin.login');
        }
        
        Teacher::findOrFail($id)->delete();
        
        return redirect()->route('admin.teachers.index')->with('success', 'Teacher record deleted successfully!');
    }
}