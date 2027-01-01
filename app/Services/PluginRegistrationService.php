<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);
namespace App\Services;

use App\Security\PluginRequestNonceStore;
use RuntimeException;

final class PluginRegistrationService
{
    public function __construct(private readonly PluginRequestNonceStore $nonces, private readonly PluginRegistrationFileStore $store) {}

    public function requestRegistration(array $input): array
    {
        $this->coreKeyId();
        $deployment=(string)($input['deployment_type']??'');
        $publicKey=(string)($input['public_key']??'');
        $nonce=(string)($input['nonce']??'');
        $timestamp=filter_var($input['timestamp']??null,FILTER_VALIDATE_INT);
        $signature=(string)($input['signature']??'');
        if (!in_array($deployment,['local','remote'],true) || !is_int($timestamp) || abs(time()-$timestamp)>180) throw new RuntimeException('Invalid registration request.');
        $key=self::decode($publicKey); $sig=self::decode($signature);
        if ($key===null || strlen($key)!==SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES || $sig===null || strlen($sig)!==SODIUM_CRYPTO_SIGN_BYTES) throw new RuntimeException('Invalid registration key or signature.');
        $keyId=substr(hash('sha256',$key),0,32);
        $details=[
            'display_name'=>$this->cleanText($input['display_name']??'',120),
            'description'=>$this->cleanText($input['description']??'',2000),
            'version'=>$this->cleanText($input['version']??'',64),
            'operator'=>$this->cleanText($input['operator']??'',160),
            'deployment_type'=>$deployment,
            'requested_scopes'=>$this->normalizeScopes($input['requested_scopes']??[]),
        ];
        if ($details['display_name']==='') throw new RuntimeException('Plugin display name is required.');
        $transcript=self::canonical(['protocol'=>'yvsou-plugin-registration-v1','details'=>$details,'public_key'=>$publicKey,'nonce'=>$nonce,'timestamp'=>$timestamp]);
        if (!sodium_crypto_sign_verify_detached($sig,$transcript,$key)) throw new RuntimeException('Registration proof of possession failed.');
        if (!$this->nonces->claim('registration-'.$keyId,'initial',$nonce,300)) throw new RuntimeException('Registration nonce was already used or replay protection is unavailable.');
        $record=$this->store->synchronized(function(array &$data) use($details,$publicKey,$keyId): array {
            foreach($data['registrations'] as $existing) {
                if (($existing['key_id']??null)!==$keyId) continue;
                if (!hash_equals((string)$existing['public_key'],$publicKey)) throw new RuntimeException('Registration key collision.');
                if (($existing['status']??null)==='revoked') throw new RuntimeException('This plugin identity has been revoked permanently.');
                $requested = array_values(array_unique(array_merge((array)($existing['requested_scopes']??[]), $details['requested_scopes'])));
                $approved = (array)($existing['approved_scopes']??[]);
                $existing['requested_scopes'] = $requested;
                $existing['pending_scope_approval'] = array_values(array_diff($requested, $approved));
                $existing['updated_at'] = now()->toISOString();
                $data['registrations'][$this->indexById($data,(string)$existing['id'])] = $existing;
                return $existing;
            }
            $record=['id'=>(string)\Illuminate\Support\Str::uuid(),'key_id'=>$keyId,'public_key'=>$publicKey]+$details+[
                'status'=>'pending','credential_generation'=>0,'approved_scopes'=>[],'pending_scope_approval'=>[],'runtime_metadata'=>null,'observed_ip'=>null,
                'approved_at'=>null,'enabled_at'=>null,'disabled_at'=>null,'revoked_at'=>null,
                'last_seen_at'=>null,'created_at'=>now()->toISOString(),'updated_at'=>now()->toISOString()
            ];
            $data['registrations'][]=$record;
            return $record;
        });
        return $this->registrationResponse($record);
    }

    public function poll(string $id,string $keyId,string $nonce,int $timestamp,string $signature): array
    {
        if (abs(time()-$timestamp)>180) throw new RuntimeException('Registration poll timestamp is outside the allowed window.');
        $record=$this->findById($id);
        if (!$record || !hash_equals((string)$record['key_id'],$keyId)) throw new RuntimeException('Registration identity not found.');
        $key=self::decode((string)$record['public_key']); $sig=self::decode($signature);
        if (!$key || !$sig || strlen($sig)!==SODIUM_CRYPTO_SIGN_BYTES) throw new RuntimeException('Invalid registration poll signature.');
        $transcript=self::canonical(['protocol'=>'yvsou-plugin-registration-poll-v1','registration_id'=>$id,'key_id'=>$keyId,'nonce'=>$nonce,'timestamp'=>$timestamp]);
        if (!sodium_crypto_sign_verify_detached($sig,$transcript,$key)) throw new RuntimeException('Registration poll proof failed.');
        if (!$this->nonces->claim('registration-'.$id,$keyId,$nonce,300)) throw new RuntimeException('Registration poll replay detected.');
        return $this->registrationResponse($record);
    }

    public function approve(string $id,array $scopes): array
    {
        $this->coreKeyId(); $normalized=$this->normalizeScopes($scopes);
        $record=$this->store->synchronized(function(array &$data) use($id,$normalized): array {
            $i=$this->indexById($data,$id); if($i===null) throw new RuntimeException('Plugin registration not found.');
            $requested=$data['registrations'][$i]['requested_scopes']??[];
            if(array_diff($normalized,is_array($requested)?$requested:[])!==[]) throw new RuntimeException('Approved scopes must be among the scopes requested by the plugin.');
            $status=$data['registrations'][$i]['status'];
            $pending = (array)($data['registrations'][$i]['pending_scope_approval'] ?? []);
            if ($status === 'pending') {
                $allowed = is_array($requested) ? $requested : [];
                $data['registrations'][$i]['status'] = 'registered';
                $data['registrations'][$i]['approved_scopes'] = $normalized;
            } elseif (in_array($status, ['registered','enabled','disabled'], true) && $pending !== []) {
                $allowed = $pending;
                $data['registrations'][$i]['approved_scopes'] = array_values(array_unique(array_merge((array)($data['registrations'][$i]['approved_scopes'] ?? []), $normalized)));
                $data['registrations'][$i]['pending_scope_approval'] = array_values(array_diff($pending, $normalized));
            } else {
                throw new RuntimeException('There is no pending registration or scope approval request.');
            }
            if (array_diff($normalized, $allowed) !== []) throw new RuntimeException('Approved scopes must be among the scopes awaiting approval.');
            $data['registrations'][$i]['approved_at']=now()->toISOString();
            $data['registrations'][$i]['updated_at']=now()->toISOString();
            return $data['registrations'][$i];
        });
        return $this->registrationResponse($record);
    }

    public function enable(string $id): array
    {
        return $this->changeStatus($id,['registered','disabled'],'enabled','enabled_at');
    }

    public function disable(string $id): array
    {
        return $this->changeStatus($id,['enabled'],'disabled','disabled_at');
    }

    public function revoke(string $id): array
    {
        $this->coreKeyId();
        $record=$this->store->synchronized(function(array &$data) use($id): array {
            $i=$this->indexById($data,$id); if($i===null) throw new RuntimeException('Plugin registration not found.');
            $data['registrations'][$i]['status']='revoked';
            $data['registrations'][$i]['credential_generation']=(int)($data['registrations'][$i]['credential_generation']??0)+1;
            $data['registrations'][$i]['approved_scopes']=[];
            $data['registrations'][$i]['revoked_at']=now()->toISOString();
            $data['registrations'][$i]['updated_at']=now()->toISOString();
            return $data['registrations'][$i];
        });
        return $this->registrationResponse($record);
    }

    private function changeStatus(string $id,array $from,string $to,string $dateField): array
    {
        $this->coreKeyId();
        $record=$this->store->synchronized(function(array &$data) use($id,$from,$to,$dateField): array {
            $i=$this->indexById($data,$id); if($i===null) throw new RuntimeException('Plugin registration not found.');
            if(!in_array($data['registrations'][$i]['status'],$from,true)) throw new RuntimeException('Invalid plugin registration state transition.');
            $data['registrations'][$i]['status']=$to;
            $data['registrations'][$i]['credential_generation']=(int)($data['registrations'][$i]['credential_generation']??0)+1;
            $data['registrations'][$i][$dateField]=now()->toISOString();
            $data['registrations'][$i]['updated_at']=now()->toISOString();
            return $data['registrations'][$i];
        });
        return $this->registrationResponse($record);
    }

    public function updateRuntimeMetadata(string $keyId,array $metadata,string $signature,string $nonce,int $timestamp,string $observedIp): array
    {
        $this->coreKeyId();
        if(abs(time()-$timestamp)>180) throw new RuntimeException('Signed metadata timestamp is outside the allowed window.');
        $record=$this->findByKey($keyId);
        if(!$record||!in_array($record['status'],['registered','enabled','disabled'],true)) throw new RuntimeException('Plugin registration is not approved.');
        $key=self::decode((string)$record['public_key']); $sig=self::decode($signature);
        if(!$key||!$sig||strlen($sig)!==SODIUM_CRYPTO_SIGN_BYTES) throw new RuntimeException('Invalid signed metadata request.');
        $allowed=['endpoint'=>true,'namespace'=>true,'ip_address'=>true,'port'=>true,'version'=>true]; $clean=[];
        foreach($metadata as $field=>$value) if(isset($allowed[$field])&&(is_string($value)||is_int($value))) $clean[$field]=$value;
        if(isset($clean['ip_address'])&&filter_var($clean['ip_address'],FILTER_VALIDATE_IP)===false) throw new RuntimeException('Plugin-reported IP address is invalid.');
        if(isset($clean['port'])&&(!is_int($clean['port'])||$clean['port']<1||$clean['port']>65535)) throw new RuntimeException('Plugin-reported port is invalid.');
        if(isset($clean['namespace'])&&!preg_match('/\A[a-z][a-z0-9_-]{1,63}\z/D',(string)$clean['namespace'])) throw new RuntimeException('Plugin namespace is invalid.');
        if(isset($clean['namespace'])!==isset($clean['endpoint'])) throw new RuntimeException('Plugin namespace and endpoint must be published together.');
        foreach(['endpoint'] as $field) if(isset($clean[$field])) { $url=parse_url((string)$clean[$field]); if(!is_array($url)||($url['scheme']??null)!=='https'||empty($url['host'])||isset($url['user'])||isset($url['pass'])) throw new RuntimeException('Plugin endpoints must be HTTPS URLs without embedded credentials.'); }
        $transcript=self::canonical(['protocol'=>'yvsou-plugin-runtime-metadata-v1','registration_id'=>$record['id'],'key_id'=>$keyId,'metadata'=>$clean,'nonce'=>$nonce,'timestamp'=>$timestamp]);
        if(!sodium_crypto_sign_verify_detached($sig,$transcript,$key)) throw new RuntimeException('Runtime metadata signature verification failed.');
        if(!$this->nonces->claim('registration-'.$record['id'],$keyId,$nonce,300)) throw new RuntimeException('Runtime metadata nonce replay detected.');
        $record=$this->store->synchronized(function(array &$data) use($record,$clean,$observedIp): array {
            foreach($data['registrations'] as $other) {
                if(($other['id']??null)!==$record['id'] && ($other['status']??null)!=='revoked'
                    && isset($clean['namespace']) && ($other['runtime_metadata']['namespace']??null)===$clean['namespace']) {
                    throw new RuntimeException('Plugin namespace is already registered.');
                }
            }
            $i=$this->indexById($data,$record['id']);
            if($i===null||!in_array($data['registrations'][$i]['status'],['registered','enabled','disabled'],true)) throw new RuntimeException('Registration state changed before metadata update.');
            $data['registrations'][$i]['runtime_metadata']=$clean;
            $data['registrations'][$i]['observed_ip']=$observedIp;
            $data['registrations'][$i]['last_seen_at']=now()->toISOString();
            $data['registrations'][$i]['updated_at']=now()->toISOString();
            return $data['registrations'][$i];
        });
        return $this->registrationResponse($record);
    }

    public function enabledIdentity(string $id,string $keyId): ?array
    {
        $record=$this->findById($id);
        if(!$record||$record['status']!=='enabled'||!hash_equals((string)$record['key_id'],$keyId)) return null;
        return ['id'=>$record['id'],'key_id'=>$record['key_id'],'public_key'=>$record['public_key'],'namespace'=>(string)($record['runtime_metadata']['namespace']??''),'scopes'=>$record['approved_scopes'],'credential_generation'=>(int)($record['credential_generation']??0)];
    }

    /** Resolve an enabled plugin endpoint only when the requested capability is approved. */
    public function enabledService(string $namespace, string $scope): ?array
    {
        if (!preg_match('/\A[a-z][a-z0-9_-]{1,63}\z/D', $namespace)
            || !preg_match('/\A[a-z][a-z0-9._-]{0,95}\z/D', $scope)) return null;
        return $this->store->synchronized(static function(array &$data) use($namespace,$scope): ?array {
            foreach($data['registrations'] as $record) {
                $metadata=$record['runtime_metadata']??null;
                if(($record['status']??null)!=='enabled'||!is_array($metadata)
                    ||($metadata['namespace']??null)!==$namespace
                    ||!in_array($scope,(array)($record['approved_scopes']??[]),true)
                    ||!is_string($metadata['endpoint']??null)) continue;
                return ['registration_id'=>$record['id'],'key_id'=>$record['key_id'],
                    'endpoint'=>$metadata['endpoint'],'namespace'=>$namespace,'scopes'=>$record['approved_scopes']];
            }
            return null;
        });
    }

    public function identityMatchesNamespace(string $registrationId, string $namespace): bool
    {
        return $this->store->synchronized(static function(array &$data) use($registrationId,$namespace): bool {
            foreach($data['registrations'] as $record) {
                if(($record['id']??null)===$registrationId) {
                    return ($record['status']??null)==='enabled'
                        && ($record['runtime_metadata']['namespace']??null)===$namespace;
                }
            }
            return false;
        });
    }

    public function enabledPluginsForScope(string $scope): array
    {
        if (!preg_match('/\A[a-z][a-z0-9._-]{0,95}\z/D', $scope)) return [];
        return $this->store->synchronized(static function(array &$data) use($scope): array {
            $plugins = [];
            foreach ($data['registrations'] as $record) {
                $metadata = $record['runtime_metadata'] ?? null;
                if (($record['status'] ?? null) !== 'enabled' || !is_array($metadata)
                    || !in_array($scope, (array) ($record['approved_scopes'] ?? []), true)
                    || !is_string($metadata['namespace'] ?? null) || !is_string($metadata['endpoint'] ?? null)) continue;
                $plugins[] = ['namespace'=>$metadata['namespace'],'display_name'=>$record['display_name'] ?? $metadata['namespace']];
            }
            return $plugins;
        });
    }

    public function all(): array
    {
        return $this->store->synchronized(static function(array &$data): array {
            return array_map(static function(array $r): array { unset($r['public_key']); return $r; },array_values($data['registrations']));
        });
    }

    public function registrationResponse(array $record): array
    {
        $receipt=['protocol'=>'yvsou-plugin-approval-v1','core_key_id'=>$this->coreKeyId(),
            'registration_id'=>$record['id'],'plugin_key_id'=>$record['key_id'],
            'deployment_type'=>$record['deployment_type'],'status'=>$record['status'],
            'approved_scopes'=>$record['approved_scopes']??[],'issued_at'=>now()->timestamp];
        $secret=self::decode((string)config('plugins.core_signing_secret_key'));
        if($secret===null||strlen($secret)!==SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) throw new RuntimeException('Core registration signing key is not configured.');
        $public=sodium_crypto_sign_publickey_from_secretkey($secret);
        return ['registration'=>$receipt,'core_public_key'=>self::encode($public),'signature'=>self::encode(sodium_crypto_sign_detached(self::canonical($receipt),$secret))];
    }

    private function findById(string $id): ?array { return $this->store->synchronized(function(array &$d) use($id): ?array { $i=$this->indexById($d,$id); return $i===null?null:$d['registrations'][$i]; }); }
    private function findByKey(string $key): ?array { return $this->store->synchronized(static function(array &$d) use($key): ?array { foreach($d['registrations'] as $r) if(($r['key_id']??null)===$key) return $r; return null; }); }
    private function indexById(array $data,string $id): ?int { foreach($data['registrations'] as $i=>$r) if((string)($r['id']??'')===$id) return $i; return null; }
    private function normalizeScopes(mixed $scopes): array
    {
        if(!is_array($scopes)) throw new RuntimeException('Invalid plugin scopes.');
        $normalized=[];
        foreach($scopes as $scope) { if(!is_string($scope)||!preg_match('/\A[a-z][a-z0-9._-]{0,95}\z/D',$scope)) throw new RuntimeException('Invalid plugin scope.'); $normalized[$scope]=true; }
        return array_keys($normalized);
    }
    private function cleanText(mixed $value,int $max): string { return is_string($value)?mb_substr(trim(strip_tags($value)),0,$max):''; }
    private function coreKeyId(): string { $secret=self::decode((string)config('plugins.core_signing_secret_key')); if($secret===null||strlen($secret)!==SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) throw new RuntimeException('Core registration signing key is not configured.'); return substr(hash('sha256',sodium_crypto_sign_publickey_from_secretkey($secret)),0,32); }
    private static function canonical(array $v): string { return json_encode($v,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR); }
    private static function encode(string $v): string { return rtrim(strtr(base64_encode($v),'+/','-_'),'='); }
    private static function decode(string $v): ?string { if($v===''||!preg_match('/\A[A-Za-z0-9_-]+\z/D',$v)) return null; $d=base64_decode(strtr($v,'-_','+/').str_repeat('=',(4-strlen($v)%4)%4),true); return is_string($d)?$d:null; }
}
