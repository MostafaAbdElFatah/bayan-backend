<?php

use App\Shared\Enums\ContentStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('response_methodology_steps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('answer_id')->constrained('answers')->restrictOnDelete();
            $table->unsignedTinyInteger('methodology_type');
            $table->unsignedSmallInteger('step_order');
            $table->timestamps();

            $table->unique(['answer_id', 'step_order']);
            $table->index(['answer_id', 'methodology_type']);
        });

        Schema::create('response_methodology_step_translations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('step_id')->constrained('response_methodology_steps')->restrictOnDelete();
            $table->foreignId('language_id')->constrained('languages')->restrictOnDelete();
            $table->string('name', 255);
            $table->text('description');
            $table->unsignedTinyInteger('status')->default(ContentStatus::Pending->value);
            $table->foreignId('translated_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->unique(['step_id', 'language_id'], 'resp_method_step_trans_step_lang_unique');
            $table->index(['language_id', 'status'], 'resp_method_step_trans_lang_status_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('response_methodology_step_translations');
        Schema::dropIfExists('response_methodology_steps');
    }
};
