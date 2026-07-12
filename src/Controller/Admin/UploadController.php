<?php

namespace App\Controller\Admin;

use App\Service\ImageStorage;
use App\Service\ImageStorageException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Admin (ROLE_ADMIN) image uploads. Stores the file under public/uploads and
 * returns its public URL, which the editor inserts into the post as Markdown.
 */
class UploadController extends AbstractController
{
    #[Route('/api/admin/uploads', name: 'api_admin_upload', methods: ['POST'])]
    public function upload(Request $request, ImageStorage $storage): JsonResponse
    {
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            return $this->json(['error' => 'no_file', 'message' => 'Attach an image in the "file" field.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $name = $storage->store($file);
        } catch (ImageStorageException $e) {
            return $this->json(['error' => $e->errorCode, 'message' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $url = '/uploads/'.$name;

        return $this->json(['url' => $url, 'filename' => $name], Response::HTTP_CREATED);
    }
}
