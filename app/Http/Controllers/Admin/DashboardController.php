<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Teacher;
use App\Models\TrainingProgram;
use App\Models\Credit;
use App\Models\Promotion;
use App\Models\Enrollment;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index()
    {
        if (!session('admin_logged_in')) {
            return redirect()->route('admin.login');
        }
        
        // Key Performance Indicators
        $totalTeachers = Teacher::count();
        $activeTeachers = Teacher::where('status', 'active')->count();
        $totalTrainingPrograms = TrainingProgram::count();
        $activePrograms = TrainingProgram::where('status', 'active')->count();
        $completedPrograms = TrainingProgram::where('status', 'completed')->count();
        $totalCreditsAwarded = Credit::sum('credits_earned');
        $pendingPromotions = Promotion::where('status', 'pending')->count();
        $approvedPromotions = Promotion::where('status', 'approved')->count();
        $activeEnrollments = Enrollment::where('status', 'enrolled')->count();
        $completedEnrollments = Enrollment::where('status', 'completed')->count();
        
        // Calculate teacher engagement rate
        $engagementRate = $totalTeachers > 0 ? round(($activeEnrollments / $totalTeachers) * 100, 1) : 0;
        
        // Calculate program completion rate
        $totalEnrollments = Enrollment::count();
        $completionRate = $totalEnrollments > 0 ? round(($completedEnrollments / $totalEnrollments) * 100, 1) : 0;
        
        // Recent enrollments
        $recentEnrollments = Enrollment::with(['teacher', 'trainingProgram'])
            ->orderBy('enrolled_at', 'desc')
            ->limit(10)
            ->get();
        
        // Upcoming training programs
        $upcomingPrograms = TrainingProgram::where('status', 'scheduled')
            ->where('start_date', '>', now())
            ->orderBy('start_date', 'asc')
            ->limit(5)
            ->get();
        
        // Top performers (teachers with highest credits)
        $topPerformers = Teacher::withSum('credits', 'credits_earned')
            ->orderBy('credits_sum_credits_earned', 'desc')
            ->limit(5)
            ->get();
        
        // Training programs by category
        $programsByCategory = TrainingProgram::select('category', DB::raw('count(*) as count'))
            ->groupBy('category')
            ->get();
        
        return view('admin.dashboard', compact(
            'totalTeachers',
            'activeTeachers',
            'totalTrainingPrograms',
            'activePrograms',
            'completedPrograms',
            'totalCreditsAwarded',
            'pendingPromotions',
            'approvedPromotions',
            'activeEnrollments',
            'completedEnrollments',
            'engagementRate',
            'completionRate',
            'recentEnrollments',
            'upcomingPrograms',
            'topPerformers',
            'programsByCategory'
        ));
    }
}