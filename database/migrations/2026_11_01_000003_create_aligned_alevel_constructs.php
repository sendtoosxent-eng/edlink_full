<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('curriculum_constructs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('profile_id')->constrained('curriculum_profiles');
            $t->foreignId('subject_id')->constrained();
            $t->string('code', 50);
            $t->string('title');
            $t->unsignedTinyInteger('paper_number');
            $t->json('bands');
            $t->string('source_url', 1000);
            $t->timestamps();
            $t->unique(['profile_id', 'subject_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('curriculum_constructs');
    }
};
