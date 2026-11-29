<?php

namespace App\Http\Controllers;

use App\Enums\DocumentStatus;
use App\Enums\OutgoingAuthorizationStatus;
use App\Models\Document;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class DocumentTemplateController extends Controller
{
    public function download(Document $document): Response
    {
        Gate::authorize('view', $document);
        abort_unless(
            $document->general_status === DocumentStatus::DRAFT
            && $document->documentType->uses_correlative
            && $document->code !== null
            && in_array($document->authorization_status, [
                OutgoingAuthorizationStatus::NOT_REQUESTED,
                OutgoingAuthorizationStatus::RETURNED,
            ], true),
            404,
        );

        $document->loadMissing(['originUnit', 'recipients.unit', 'recipients.user']);
        $mainRecipients = $document->recipients->where('requires_response', true)
            ->map(fn ($recipient): string => $recipient->user?->displayName() ?? $recipient->unit->name)
            ->values();
        $copies = $document->recipients->where('requires_response', false)
            ->map(fn ($recipient): string => $recipient->user?->displayName() ?? $recipient->unit->name)
            ->values();
        $date = ($document->correlative_reserved_at ?? $document->created_at)
            ->timezone(config('app.timezone'))
            ->translatedFormat('d \d\e F \d\e Y');
        $recipient = $mainRecipients->isEmpty() ? '________________________________________' : $mainRecipients->join('; ');
        $subject = blank($document->subject) || $document->subject === 'Pendiente de redacción'
            ? '____________________________'
            : $document->subject;
        $contents = $this->wordDocument([
            ['text' => $document->code, 'align' => 'right', 'bold' => true],
            ['text' => 'La Paz, '.$date, 'align' => 'right'],
            ['text' => ''],
            ['text' => 'Señor(a):'],
            ['text' => $recipient, 'bold' => true],
            ['text' => 'Presente.-'],
            ['text' => ''],
            ['text' => 'Ref.: '.$subject, 'bold' => true],
            ...array_fill(0, 10, ['text' => '']),
            ...($copies->isEmpty() ? [] : [['text' => 'cc: '.$copies->join(' · ')]]),
        ]);
        $filename = Str::slug($document->documentType->name.'-'.$document->correlative_number).'.docx';

        return response($contents, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /** @param array<int, array{text: string, align?: string, bold?: bool}> $paragraphs */
    private function wordDocument(array $paragraphs): string
    {
        $body = collect($paragraphs)->map(function (array $paragraph): string {
            $text = htmlspecialchars($paragraph['text'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $alignment = ($paragraph['align'] ?? 'left') === 'right' ? '<w:jc w:val="right"/>' : '';
            $bold = ($paragraph['bold'] ?? false) ? '<w:b/>' : '';

            return '<w:p><w:pPr>'.$alignment.'</w:pPr><w:r><w:rPr>'.$bold.'</w:rPr><w:t xml:space="preserve">'.$text.'</w:t></w:r></w:p>';
        })->implode('');
        $documentXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
            .$body.'<w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1417" w:right="1417" w:bottom="1417" w:left="1417"/></w:sectPr></w:body></w:document>';
        $path = tempnam(sys_get_temp_dir(), 'document-template-');
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
        $zip->addFromString('word/document.xml', $documentXml);
        $zip->close();
        $contents = (string) file_get_contents($path);
        @unlink($path);

        return $contents;
    }
}
