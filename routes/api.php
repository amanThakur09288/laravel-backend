<?php

use App\Http\Controllers\Api\AdminUserController;
use App\Http\Controllers\Api\AssessmentAttemptController;
use App\Http\Controllers\Api\AssessmentQuizController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BatchController;
use App\Http\Controllers\Api\ContactMessageController;
use App\Http\Controllers\Api\CourseController;
use App\Http\Controllers\Api\CourseLessonController;
use App\Http\Controllers\Api\CourseResourceController;
use App\Http\Controllers\Api\CourseSectionController;
use App\Http\Controllers\Api\HelloController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\QuizAttemptController;
use App\Http\Controllers\Api\QuizController;
use App\Http\Controllers\Api\QuizResultController;
use App\Http\Controllers\Api\ServiceController;
use App\Http\Controllers\Api\StudentAuthController;
use App\Http\Controllers\Api\StudentController;
use App\Http\Controllers\Api\StudentLearningController;
use Illuminate\Support\Facades\Route;

Route::get('/hello', [HelloController::class, 'hello']);
Route::get('/csrf-cookie', fn () => response()->json(['success' => true]));
Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:login');

Route::get('/public/batches', [BatchController::class, 'publicIndex']);

Route::get('/public/batches/{slug}', [BatchController::class, 'publicShow'])
    ->where('slug', '[a-z0-9\-]+');

Route::get('/public/courses', [CourseController::class, 'publicIndex']);

Route::get('/public/courses/{slug}', [CourseController::class, 'publicShow'])
    ->where('slug', '[a-z0-9\-]+');

Route::get('/public/courses/{slug}/lessons/{lesson}/video', [CourseController::class, 'streamLessonVideo'])->name('public.courses.lessons.video');

Route::get('/public/services', [ServiceController::class, 'publicIndex']);

Route::get('/public/services/{slug}', [ServiceController::class, 'publicShow'])
    ->where('slug', '[a-z0-9\-]+');

Route::post('/contact', [ContactMessageController::class, 'store'])
    ->middleware('throttle:5,10');

Route::get('/public/quizzes', [QuizController::class, 'publicIndex']);

Route::get('/public/quizzes/{id}', [QuizController::class, 'publicShow'])
    ->whereNumber('id');

Route::get('/public/assessments', [AssessmentQuizController::class, 'studentIndex']);
Route::get('/public/assessments/{assessment}', [AssessmentQuizController::class, 'studentShow'])
    ->whereNumber('assessment');

Route::get('/public/certificates/{token}', [StudentLearningController::class, 'verifyCertificate']);

/*
|--------------------------------------------------------------------------
| STUDENT AUTHENTICATION
|--------------------------------------------------------------------------
*/

Route::prefix('student')
    ->middleware('throttle:10,1')
    ->group(function () {
        Route::post('/register', [StudentAuthController::class, 'register']);
        Route::post('/login', [StudentAuthController::class, 'login']);
    });

/*
|--------------------------------------------------------------------------
| AUTHENTICATED STUDENT ROUTES
|--------------------------------------------------------------------------
*/

Route::middleware([
    'auth:sanctum',
    'role:user',
])->prefix('student')->group(function () {
    Route::get('/user', [StudentAuthController::class, 'user']);
    Route::post('/logout', [StudentAuthController::class, 'logout']);
    // Standalone Assessment Quiz - student routes.
    // Route::get('/assessments', [AssessmentQuizController::class, 'studentIndex']);
    // Route::get('/assessments/{assessment}', [AssessmentQuizController::class, 'studentShow'])->whereNumber('assessment');
    Route::post('/assessments/{assessment}/attempts', [AssessmentAttemptController::class, 'store'])->whereNumber('assessment');
    Route::get('/assessment-attempts/{attempt}', [AssessmentAttemptController::class, 'show'])->whereNumber('attempt');
    Route::put('/assessment-attempts/{attempt}/answer', [AssessmentAttemptController::class, 'saveAnswer'])->whereNumber('attempt');
    Route::post('/assessment-attempts/{attempt}/submit', [AssessmentAttemptController::class, 'submit'])->whereNumber('attempt');
    Route::get('/assessment-attempts/{attempt}/result', [AssessmentAttemptController::class, 'result'])->whereNumber('attempt');

    /*
|--------------------------------------------------------------------------
| STUDENT COURSE RESOURCES
|--------------------------------------------------------------------------
*/

    Route::get('/sections/{section}/resources', [CourseResourceController::class, 'studentSectionIndex']);
    Route::get('/sections/{section}/lessons/{lesson}/resources', [CourseResourceController::class, 'studentLessonIndex']);
    Route::get('/course-resources/{resource}/download', [CourseResourceController::class, 'download'])->name('student.course-resources.download');
    Route::get('/course-resources/{resource}/preview', [CourseResourceController::class, 'preview'])->name('student.course-resources.preview');
    Route::get('/course-resources/{resource}/activity', [CourseResourceController::class, 'activity'])->name('student.course-resources.activity');
    Route::get('/courses/{course}/resources', [CourseResourceController::class, 'studentCourseIndex']);
    /*
    |--------------------------------------------------------------------------
    | STUDENT LEARNING DASHBOARD AND ENROLLMENT
    |--------------------------------------------------------------------------
    */

    Route::post('/enrollments', [StudentLearningController::class, 'enroll']);
    Route::get('/dashboard', [StudentLearningController::class, 'dashboard']);
    Route::post('/enrollments/{enrollment}/lessons/{lesson}/progress', [StudentLearningController::class, 'updateProgress']);
    Route::get('/certificates', [StudentLearningController::class, 'certificates']);
    Route::get('/certificates/{certificate}/download', [StudentLearningController::class, 'downloadCertificate']);
});

/*
|--------------------------------------------------------------------------
| STUDENT QUIZ ATTEMPTS
|--------------------------------------------------------------------------
*/

Route::middleware([
    'auth:sanctum',
    'role:user',
])->group(function () {
    Route::post('/quizzes/{quiz}/attempts', [QuizAttemptController::class, 'store']);
    Route::get('/attempts/{attempt}', [QuizAttemptController::class, 'show']);
    Route::put('/attempts/{attempt}/answers', [QuizAttemptController::class, 'saveAnswer']);
    Route::post('/attempts/{attempt}/submit', [QuizAttemptController::class, 'submit']);
    Route::get('/attempts/{attempt}/result', [QuizAttemptController::class, 'result']);
});

/*
|--------------------------------------------------------------------------
| AUTHENTICATED ADMIN AND TEACHER ROUTES
|--------------------------------------------------------------------------
*/

Route::middleware([
    'auth:sanctum',
    'role:admin,teacher',
])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'user']);

    // Standalone Assessment Quiz - Admin and Teacher routes.
    Route::apiResource('assessments', AssessmentQuizController::class);

    /*
|--------------------------------------------------------------------------
| MODULE AND LESSON RESOURCES
|--------------------------------------------------------------------------
*/

    // Module resources
    Route::get('/sections/{section}/resources', [CourseResourceController::class, 'sectionIndex']);
    Route::post('/sections/{section}/resources', [CourseResourceController::class, 'storeSection']);
    // Lesson resources
    Route::get('/sections/{section}/lessons/{lesson}/resources', [CourseResourceController::class, 'lessonIndex']);
    Route::post('/sections/{section}/lessons/{lesson}/resources', [CourseResourceController::class, 'storeLesson']);
    // Delete module or lesson resource
    Route::delete('/sections/{section}/resources/{resource}', [CourseResourceController::class, 'destroy']);
    /*
|--------------------------------------------------------------------------
| COURSE-LEVEL RESOURCES
|--------------------------------------------------------------------------
*/

    Route::get('/courses/{course}/resources', [CourseResourceController::class, 'courseIndex']);
    Route::post('/courses/{course}/resources', [CourseResourceController::class, 'storeCourse']);
    Route::delete('/courses/{course}/resources/{resource}', [CourseResourceController::class, 'destroyCourse']);

    /*
    |--------------------------------------------------------------------------
    | COURSES AND BATCHES
    |--------------------------------------------------------------------------
    */

    Route::apiResource('batches', BatchController::class);
    Route::apiResource('courses', CourseController::class);

    /*
    |--------------------------------------------------------------------------
    | COURSE SECTIONS
    |--------------------------------------------------------------------------
    */

    Route::apiResource('courses.sections', CourseSectionController::class);

    /*
    |--------------------------------------------------------------------------
    | VIDEO LESSONS
    |--------------------------------------------------------------------------
    */

    Route::apiResource(
        'sections.lessons',
        CourseLessonController::class
    )->only([
        'index',
        'show',
        'destroy',
    ]);

    /*
    |--------------------------------------------------------------------------
    | SECURE ADMIN VIDEO PLAYBACK
    |--------------------------------------------------------------------------
    */

    Route::get(
        'sections/{section}/lessons/{lesson}/video',
        [CourseLessonController::class, 'video']
    )->name('admin.sections.lessons.video');

    /*
    |--------------------------------------------------------------------------
    | QUIZZES
    |--------------------------------------------------------------------------
    */

    Route::apiResource('quizzes', QuizController::class);

    /*
    |--------------------------------------------------------------------------
    | QUIZ RESULTS
    |--------------------------------------------------------------------------
    */

    Route::get(
        '/quiz-results',
        [QuizResultController::class, 'index']
    );

    Route::get(
        '/quiz-results/{attempt}',
        [QuizResultController::class, 'show']
    );

    /*
    |--------------------------------------------------------------------------
    | MAIN ADMIN ONLY
    |--------------------------------------------------------------------------
    */

    Route::middleware('role:admin')->group(function () {
        // Global website content.
        Route::apiResource('products', ProductController::class);

        Route::apiResource('services', ServiceController::class);

        // Contact messages.
        Route::apiResource(
            'contact-messages',
            ContactMessageController::class
        )->only([
            'index',
            'show',
            'destroy',
        ]);

        // Student management.
        Route::apiResource('students', StudentController::class)
            ->only([
                'index',
                'show',
                'update',
                'destroy',
            ]);

        Route::patch(
            '/students/{student}/status',
            [StudentController::class, 'updateStatus']
        );

        // Teacher management.
        Route::prefix('admin-users')->group(function () {
            Route::get('/', [AdminUserController::class, 'index']);

            Route::post('/', [AdminUserController::class, 'store']);

            Route::get('/{admin}', [AdminUserController::class, 'show']);

            Route::put('/{admin}', [AdminUserController::class, 'update']);

            Route::patch(
                '/{admin}/status',
                [AdminUserController::class, 'updateStatus']
            );
        });
    });
});
