<?php

namespace App\Services;

use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class StatementUploader
{
    private ParameterBagInterface $params;

    public function __construct(ParameterBagInterface $params)
    {
        $this->params = $params;
    }

    public function upload(UploadedFile $file): string
    {
        $originalFilename = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $safeFilename = (string) transliterator_transliterate('Any-Latin; Latin-ASCII; [^A-Za-z0-9_-] remove; Lower()', $originalFilename);
        // The names of all the files have to fit in the url of the next page
        $fileName = substr($safeFilename, 0, 50).'-'.uniqid().'.'.$file->guessExtension();
        $file->move($this->params->get('app.statements_dir'), $fileName);

        return $fileName;
    }

    /**
     * The name of an uploaded file, without what was added for it to be unique.
     */
    public static function getOriginalName(string $fileName): string
    {
        return preg_replace('/-[0-9a-f]{13}(?=\.\w+$)/', '', $fileName) ?? $fileName;
    }
}
