<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Enrollment;
use App\Models\Teacher;
use App\Models\TrainingProgram;
use Illuminate\Http\Request;

class EnrollmentController extends Controller
{
    public function index()
    {
        if (!session('admin_logged_in')) {
            return redirect()->route('admin.login');
        }
        
        $enrollments = Enrollment::with(['teacher', 'trainingProgram'])
            ->orderBy('enrolled_at', 'desc')
            ->paginate(15);
        
        return view('admin.enrollments.index', compact('enrollments'));
    }

    public function create()
    {
        if (!session('admin_logged_in')) {
            return redirect()->route('admin.login');
        }
        
        $teachers = Teacher::where('status', 'active')->orderBy('name')->get();
        $programs = TrainingProgram::whereIn('status', ['scheduled', 'active'])->orderBy('start_date')->get();
        
        return view('admin.enrollments.create', compact('teachers', 'programs'));
    }

    public function store(Request $request)
    {
        if (!session('admin_logged_in')) {
            return redirect()->route('admin.login');
        }
        
        $validated = $request->validate([
            'teacher_id' => 'required|exists:teachers,id',
            'training_program_id' => 'required|exists:training_programs,id',
            'enrolled_at' => 'required|date',
            'status' => 'required|in:enrolled,in_progress,completed,dropped'
        ]);
        
        Enrollment::create($validated);
        
        return redirect()->route('admin.enrollments.index')->with('success', 'Teacher enrolled successfully!');
    }

    public function update(Request $request, $id)
    {
        if (!session('admin_logged_in')) {
            return redirect()->route('admin.login');
        }
        
        $enrollment = Enrollment::findOrFail($id);
        
        $validated = $request->validate([
            'status' => 'required|in:enrolled,in_progress,completed,dropped',
            'completion_date' => 'nullable|date'
        ]);
        
        $enrollment->update($validated);
        
        return redirect()->route('admin.enrollments.index')->with('success', 'Enrollment status updated successfully!');
    }

    public function destroy($id)
    {
        if (!session('admin_logged_in')) {
            return redirect()->route('admin.login');
        }
        
        Enrollment::findOrFail($id)->delete();
        
        return redirect()->route('admin.enrollments.index')->with('success', 'Enrollment record deleted successfully!');
    }
}