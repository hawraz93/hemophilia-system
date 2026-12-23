<?php

namespace App\Services\Word;

use App\Models\OfficialMail;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Editable Word (.docx) version of an official letter. */
class OfficialMailWordReport
{
    /** Shown when the letter was saved without a body; the printed letter uses the same text. */
    public const DEFAULT_BODY = "سڵاو و ڕێز ...\nئاماژە بە بابەتەکە، داواکارین لە بەڕێزتان هاوکاری و کارئاسانی پێویستمان بۆ بکەن.";

    public static function download(OfficialMail $mail): BinaryFileResponse
    {
        $doc = new WordDocument('نوسراوی فەرمی - '.$mail->mail_number);
        $doc->letterhead(number: $mail->mail_number, date: $mail->mail_date->format('Y-m-d'));
        $doc->addressee($mail->sender_recipient ?? '', $mail->reason_subject ?? '');
        $doc->letterText($mail->letter_body ?: self::DEFAULT_BODY);
        $doc->signature();

        return $doc->download('official-mail-'.$mail->mail_number);
    }
}
