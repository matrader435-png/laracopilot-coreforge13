<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Teacher;
use App\Models\TrainingProgram;
use App\Models\Credit;
use App\Models\Enrollment;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    public function index()
    {
        if (!session('admin_logged_in')) {
            return redirect()->route('admin.login');
        }
        
        return view('admin.reports.index');
    }

    public function teacherProgress()
    {
        if (!session('admin_logged_in')) {
            return redirect()->route('admin.login');
        }
        
        $teachers = Teacher::withSum('credits', 'credits_earned')
            ->withCount('enrollments')
            ->orderBy('credits_sum_credits_earned', 'desc')
            ->get();
        
        return view('admin.reports.teacher-progress', compact('teachers'));
    }

    public function trainingAnalytics()
    {
        if (!session('admin_logged_in')) {
            return redirect()->route('admin.login');
        }
        
        $programStats = TrainingProgram::select(
                'category',
                DB::raw('count(*) as total_programs'),
                DB::raw('sum(duration_hours) as total_hours'),
                DB::raw('avg(credit_hours) as avg_credits')
            )
            ->groupBy('category')
            ->get();
        
        $monthlyEnrollments = Enrollment::select(
                DB::raw('DATE_FORMAT(enrolled_at, "%Y-%m") as month'),
                DB::raw('count(*) as enrollments')
            )
            ->groupBy('month')
            ->orderBy('month', 'desc')
            ->limit(12)
            ->get();
        
        return view('admin.reports.training-analytics', compact('programStats', 'monthlyEnrollments'));
    }

    public function creditSummary()
    {
        if (!session('admin_logged_in')) {
            return redirect()->route('admin.login');
        }
        
        $creditSummary = Teacher::select(
                'teachers.id',
                'teachers.name',
                'teachers.department',
                DB::raw('COALESCE(SUM(credits.credits_earned), 0) as total_credits'),
                DB::raw('COUNT(DISTINCT credits.id) as total_trainings')
            )
            ->leftJoin('credits', 'teachers.id', '=', 'credits.teacher_id')
            ->groupBy('teachers.id', 'teachers.name', 'teachers.department')
            ->orderBy('total_credits', 'desc')
            ->get();
        
        return view('admin.reports.credit-summary', compact('creditSummary'));
    }
}