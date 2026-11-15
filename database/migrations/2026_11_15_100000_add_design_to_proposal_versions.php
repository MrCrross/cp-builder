<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Настройки оформления публичного документа (цвета, шрифт, фон, логотип) —
 * свойство версии, редактируется в черновике, снапшотится при выпуске.
 * Только добавление колонки: rebuild таблицы не вызывается, raw partial
 * unique-индексы (proposal_versions_one_draft/one_issued) не трогаем.
 * Версии без design рендерятся дефолтной темой (обратная совместимость).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proposal_versions', function (Blueprint $table) {
            $table->jsonb('design')->nullable()->after('branding_snapshot');
        });
    }

    public function down(): void
    {
        Schema::table('proposal_versions', function (Blueprint $table) {
            $table->dropColumn('design');
        });
    }
};
