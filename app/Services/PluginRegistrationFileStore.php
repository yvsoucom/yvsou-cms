<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);
namespace App\Services;
use Illuminate\Support\Str;
use RuntimeException;

final class PluginRegistrationFileStore
{
    public function __construct(private readonly ?string $directory = null) {}
    /** @param callable(array<string, mixed>&):mixed $callback */
    public function synchronized(callable $callback): mixed
    {
        $directory=$this->directory??(string)config('plugins.registration_path',storage_path('app/private/plugin-registrations'));
        if(!is_dir($directory)&&!@mkdir($directory,0700,true)&&!is_dir($directory)) throw new RuntimeException('Plugin registration storage is unavailable.');
        if(is_link($directory)||!@chmod($directory,0700)) throw new RuntimeException('Plugin registration storage directory is unsafe.');
        $lockPath=$directory.DIRECTORY_SEPARATOR.'.registry.lock';
        $path=$directory.DIRECTORY_SEPARATOR.'registry.json';
        if(is_link($lockPath)||is_link($path)) throw new RuntimeException('Plugin registration storage contains an unsafe symbolic link.');
        $lock=@fopen($lockPath,'c+b');
        if($lock===false) throw new RuntimeException('Plugin registration lock is unavailable.');
        try {
            if(is_link($lockPath)||!@chmod($lockPath,0600)||!flock($lock,LOCK_EX)) throw new RuntimeException('Could not safely lock plugin registration storage.');
            $data=$this->read($path);
            $result=$callback($data);
            $this->write($path,$data);
            return $result;
        } finally {
            flock($lock,LOCK_UN);
            fclose($lock);
        }
    }

    private function read(string $path): array
    {
        if(is_link($path)) throw new RuntimeException('Plugin registration file must not be a symbolic link.');
        if(!is_file($path)) return ['version'=>2,'registrations'=>[]];
        $raw=@file_get_contents($path);
        if(!is_string($raw)) throw new RuntimeException('Plugin registration storage cannot be read.');
        try { $data=json_decode($raw,true,512,JSON_THROW_ON_ERROR); }
        catch(\JsonException $e) { throw new RuntimeException('Plugin registration storage is corrupt; refusing to continue.',0,$e); }
        if(!is_array($data)||!is_int($data['version']??null)||!is_array($data['registrations']??null)) throw new RuntimeException('Plugin registration storage has an unsupported format.');

        if($data['version']===1) {
            $migrated=[];
            foreach($data['registrations'] as $old) {
                if(!is_array($old)||!isset($old['public_key'],$old['key_id'])) throw new RuntimeException('Legacy plugin registration record is invalid.');
                $oldStatus=(string)($old['status']??'pending');
                $status=match($oldStatus) {
                    'pending'=>'pending',
                    'approved'=>'registered',
                    'revoked'=>'revoked',
                    default=>throw new RuntimeException('Legacy plugin registration state is unsupported.')
                };
                $scopes=$old['approved_scopes']??[];
                if(!is_array($scopes)) throw new RuntimeException('Legacy plugin scopes are invalid.');
                $migrated[]=[
                    'id'=>(string)Str::uuid(),
                    'key_id'=>(string)$old['key_id'],
                    'public_key'=>(string)$old['public_key'],
                    'display_name'=>(string)($old['plugin_slug']??'Legacy plugin'),
                    'description'=>'Migrated registration; review the plugin details before enabling.',
                    'version'=>'',
                    'operator'=>'',
                    'deployment_type'=>in_array($old['deployment_type']??null,['local','remote'],true)?$old['deployment_type']:'remote',
                    'requested_scopes'=>array_values(array_filter($scopes,static fn($scope): bool => is_string($scope)&&preg_match('/\\A[a-z][a-z0-9._-]{0,95}\\z/D',$scope)===1)),
                    'status'=>$status,
                    'approved_scopes'=>$status==='registered'?array_values(array_filter($scopes,static fn($scope): bool => is_string($scope)&&preg_match('/\\A[a-z][a-z0-9._-]{0,95}\\z/D',$scope)===1)) : [],
                    'runtime_metadata'=>is_array($old['runtime_metadata']??null)?$old['runtime_metadata']:null,
                    'observed_ip'=>$old['observed_ip']??null,
                    'approved_at'=>$old['approved_at']??null,
                    'enabled_at'=>null,
                    'disabled_at'=>null,
                    'revoked_at'=>$old['revoked_at']??null,
                    'last_seen_at'=>$old['last_seen_at']??null,
                    'created_at'=>$old['created_at']??now()->toISOString(),
                    'updated_at'=>now()->toISOString()
                ];
            }
            return ['version'=>2,'registrations'=>$migrated];
        }
        if($data['version']!==2) throw new RuntimeException('Plugin registration storage has an unsupported version.');
        return $data;
    }

    private function write(string $path,array $data): void
    {
        try { $json=json_encode($data,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n"; }
        catch(\JsonException $e) { throw new RuntimeException('Plugin registration data could not be encoded.',0,$e); }
        $temporary=$path.'.'.bin2hex(random_bytes(8)).'.tmp';
        $handle=@fopen($temporary,'xb');
        if($handle===false) throw new RuntimeException('Could not create temporary plugin registration file.');
        try {
            if(!@chmod($temporary,0600)) throw new RuntimeException('Could not protect temporary plugin registration file.');
            $length=strlen($json); $written=0;
            while($written<$length) {
                $count=fwrite($handle,substr($json,$written));
                if($count===false||$count===0) throw new RuntimeException('Could not write plugin registration file.');
                $written+=$count;
            }
            if(!fflush($handle)) throw new RuntimeException('Could not flush plugin registration file.');
            if(function_exists('fsync')&&!fsync($handle)) throw new RuntimeException('Could not sync plugin registration file.');
        } finally { fclose($handle); }
        if(is_link($path)||!@rename($temporary,$path)) { @unlink($temporary); throw new RuntimeException('Could not atomically replace plugin registration file.'); }
        if(!@chmod($path,0600)) throw new RuntimeException('Could not protect plugin registration file.');
    }
}
