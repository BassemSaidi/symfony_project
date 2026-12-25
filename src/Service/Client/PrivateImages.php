<?php
declare(strict_types=1);

namespace App\Service\Client;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\{BinaryFileResponse,ResponseHeaderBag};
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class PrivateImages
{
    public function __construct(#[Autowire('%kernel.project_dir%/var/client-images/%kernel.environment%')] private string $root) {}

    private function path(string $name,bool $draft): string
    {
        if (!preg_match('/^[a-f0-9]{48}\.webp$/D',$name)) throw new NotFoundHttpException();
        return $this->root.($draft?'/drafts/':'/files/').$name;
    }

    private function directory(string $name): void
    {
        $dir=$this->root.'/'.$name;
        if (!is_dir($dir) && !@mkdir($dir,0700,true) && !is_dir($dir)) throw new \RuntimeException('Stockage indisponible.');
    }

    public function cleanup(): void
    {
        foreach (glob($this->root.'/drafts/*.webp')?:[] as $file) {
            if (@filemtime($file)<time()-86400) @unlink($file);
        }
    }

    public function store(mixed $file): string
    {
        if (!$file instanceof UploadedFile || !$file->isValid() || $file->getSize()>5242880) {
            throw new \DomainException('Photo invalide ou supérieure à 5 Mo.');
        }
        $path=$file->getPathname();
        $type=(new \finfo(FILEINFO_MIME_TYPE))->file($path);
        $types=['image/jpeg'=>['jpg','jpeg'],'image/png'=>['png'],'image/webp'=>['webp']];
        $info=@getimagesize($path);
        if (!$info || !isset($types[$type]) || $type!==$info['mime'] || !in_array(strtolower($file->getClientOriginalExtension()),$types[$type],true)
            || preg_match('/\.(php\d*|phtml|phar|exe|svg|js|html?)\./i',$file->getClientOriginalName())
            || max($info[0],$info[1])>6000 || $info[0]*$info[1]>16000000) {
            throw new \DomainException('Choisissez une image JPEG, PNG ou WebP valide (6 000 px par côté et 16 Mpx maximum).');
        }
        $image=@imagecreatefromstring(file_get_contents($path));
        if (!$image) throw new \DomainException('Cette image est illisible.');
        $this->directory('drafts');
        $name=bin2hex(random_bytes(24)).'.webp';
        $target=$this->path($name,true);
        if (!@imagewebp($image,$target,85) || !is_file($target) || !filesize($target)) {
            @unlink($target);
            throw new \RuntimeException('Impossible de sauvegarder cette photo.');
        }
        return $name;
    }

    public function promote(string $file): void
    {
        $this->directory('files');
        if (!@copy($this->path($file,true),$this->path($file,false))) throw new \DomainException('Photo expirée. Retirez-la et ajoutez-la à nouveau.');
    }

    public function remove(array $files,bool $draft=true): void
    {
        foreach ($files as $name) @unlink($this->path($name,$draft));
    }

    public function response(string $name,bool $draft): BinaryFileResponse
    {
        $path=$this->path($name,$draft);
        if (!is_file($path)) throw new NotFoundHttpException();
        $response=new BinaryFileResponse($path,200,['Content-Type'=>'image/webp','X-Content-Type-Options'=>'nosniff','Cross-Origin-Resource-Policy'=>'same-origin'],false);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE,'photo.webp');
        return $response->setPrivate()->setCache(['no_store'=>true]);
    }
}
