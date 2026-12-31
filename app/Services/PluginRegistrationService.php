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
        $slug=(string)($input['plugin_slug']??''); $deployment=(string)($input['deployment_type']??'');
        $publicKey=(string)($input['public_key']??''); $nonce=(string)($input['nonce']??'');
        $timestamp=filter_var($input['timestamp']??null,FILTER_VALIDATE_INT); $signature=(string)($input['signature']??'');
        if (!preg_match('/\A[a-z][a-z0-9_-]{1,63}\z/D',$slug) || !in_array($deployment,['local','remote'],true) || !is_int($timestamp) || abs(time()-$timestamp)>180) throw new RuntimeException('Invalid registration request.');
        $key=self::decode($publicKey); $sig=self::decode($signature);
        if ($key===null || strlen($key)!==SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES || $sig===null || strlen($sig)!==SODIUM_CRYPTO_SIGN_BYTES) throw new RuntimeException('Invalid registration key or signature.');
        $keyId=substr(hash('sha256',$key),0,32);
        $transcript=self::canonical(['protocol'=>'yvsou-plugin-registration-v1','plugin_slug'=>$slug,'deployment_type'=>$deployment,'public_key'=>$publicKey,'nonce'=>$nonce,'timestamp'=>$timestamp]);
        if (!sodium_crypto_sign_verify_detached($sig,$transcript,$key)) throw new RuntimeException('Registration proof of possession failed.');
        if (!$this->nonces->claim('registration-'.$keyId,'initial',$nonce,300)) throw new RuntimeException('Registration nonce was already used or replay protection is unavailable.');
        $record=$this->store->synchronized(function(array &$data) use($slug,$deployment,$publicKey,$keyId): array {
            foreach($data['registrations'] as $existing) {
                if (($existing['key_id']??null)!==$keyId) continue;
                if (!hash_equals((string)$existing['public_key'],$publicKey) || $existing['plugin_slug']!==$slug || $existing['deployment_type']!==$deployment) throw new RuntimeException('This key is already bound to a different plugin identity.');
                return $existing;
            }
            $record=['id'=>$data['next_id']++,'plugin_slug'=>$slug,'key_id'=>$keyId,'public_key'=>$publicKey,'deployment_type'=>$deployment,'status'=>'pending','approved_scopes'=>[],'runtime_metadata'=>null,'observed_ip'=>null,'approved_at'=>null,'revoked_at'=>null,'last_seen_at'=>null,'created_at'=>now()->toISOString(),'updated_at'=>now()->toISOString()];
            $data['registrations'][]=$record; return $record;
        });
        return $this->registrationResponse($record);
    }

    public function approve(int $id,array $scopes): array
    {
        $this->coreKeyId(); $normalized=[];
        foreach($scopes as $scope) { if(!is_string($scope)||!preg_match('/\A[a-z][a-z0-9.*_-]{0,95}\z/D',$scope)) throw new RuntimeException('Invalid approved plugin scope.'); $normalized[$scope]=true; }
        $record=$this->store->synchronized(function(array &$data) use($id,$normalized): array {
            $i=$this->indexById($data,$id); if($i===null) throw new RuntimeException('Plugin registration not found.');
            if($data['registrations'][$i]['status']==='revoked') throw new RuntimeException('A revoked plugin registration cannot be approved.');
            $data['registrations'][$i]['status']='approved'; $data['registrations'][$i]['approved_scopes']=array_keys($normalized);
            $data['registrations'][$i]['approved_at']=now()->toISOString(); $data['registrations'][$i]['revoked_at']=null; $data['registrations'][$i]['updated_at']=now()->toISOString();
            return $data['registrations'][$i];
        });
        return $this->registrationResponse($record);
    }

    public function revoke(int $id): array
    {
        $this->coreKeyId();
        $record=$this->store->synchronized(function(array &$data) use($id): array {
            $i=$this->indexById($data,$id); if($i===null) throw new RuntimeException('Plugin registration not found.');
            $data['registrations'][$i]['status']='revoked'; $data['registrations'][$i]['approved_scopes']=[];
            $data['registrations'][$i]['revoked_at']=now()->toISOString(); $data['registrations'][$i]['updated_at']=now()->toISOString();
            return $data['registrations'][$i];
        });
        return $this->registrationResponse($record);
    }

    public function updateRuntimeMetadata(string $keyId,array $metadata,string $signature,string $nonce,int $timestamp,string $observedIp): array
    {
        $this->coreKeyId(); if(abs(time()-$timestamp)>180) throw new RuntimeException('Signed metadata timestamp is outside the allowed window.');
        $record=$this->store->synchronized(static function(array &$data) use($keyId): ?array { foreach($data['registrations'] as $r) if(($r['key_id']??null)===$keyId) return $r; return null; });
        if(!$record||$record['status']!=='approved') throw new RuntimeException('Plugin registration is not approved.');
        $key=self::decode((string)$record['public_key']); $sig=self::decode($signature);
        if($key===null||$sig===null||strlen($sig)!==SODIUM_CRYPTO_SIGN_BYTES) throw new RuntimeException('Invalid signed metadata request.');
        $allowed=['endpoint','ip_address','port','version','health_endpoint']; $clean=[];
        foreach($allowed as $field) if(array_key_exists($field,$metadata)&&(is_string($metadata[$field])||is_int($metadata[$field]))) $clean[$field]=$metadata[$field];
        if(isset($clean['ip_address'])&&filter_var($clean['ip_address'],FILTER_VALIDATE_IP)===false) throw new RuntimeException('Plugin-reported IP address is invalid.');
        if(isset($clean['port'])&&(!is_int($clean['port'])||$clean['port']<1||$clean['port']>65535)) throw new RuntimeException('Plugin-reported port is invalid.');
        if(isset($clean['endpoint'])) { $url=parse_url((string)$clean['endpoint']); if(!is_array($url)||($url['scheme']??null)!=='https'||empty($url['host'])||isset($url['user'])||isset($url['pass'])) throw new RuntimeException('Plugin endpoint must be an HTTPS URL without embedded credentials.'); }
        $transcript=self::canonical(['protocol'=>'yvsou-plugin-runtime-metadata-v1','key_id'=>$keyId,'metadata'=>$clean,'nonce'=>$nonce,'timestamp'=>$timestamp]);
        if(!sodium_crypto_sign_verify_detached($sig,$transcript,$key)) throw new RuntimeException('Runtime metadata signature verification failed.');
        if(!$this->nonces->claim($keyId,'metadata',$nonce,300)) throw new RuntimeException('Runtime metadata nonce was already used or replay protection is unavailable.');
        // Re-check approval under the same lock used by revocation, then persist atomically.
        $record=$this->store->synchronized(function(array &$data) use($keyId,$clean,$observedIp): array {
            $i=$this->indexByKey($data,$keyId); if($i===null||$data['registrations'][$i]['status']!=='approved') throw new RuntimeException('Plugin registration was revoked before metadata could be accepted.');
            $data['registrations'][$i]['runtime_metadata']=$clean; $data['registrations'][$i]['observed_ip']=$observedIp;
            $data['registrations'][$i]['last_seen_at']=now()->toISOString(); $data['registrations'][$i]['updated_at']=now()->toISOString();
            return $data['registrations'][$i];
        });
        return $this->registrationResponse($record);
    }

    /** Return the durable approval grant for an exact plugin deployment identity. */
    public function approvedScopesFor(string $pluginSlug, string $deploymentType): ?array
    {
        return $this->store->synchronized(static function (array &$data) use ($pluginSlug, $deploymentType): ?array {
            foreach ($data['registrations'] as $record) {
                if (($record['plugin_slug'] ?? null) !== $pluginSlug
                    || ($record['deployment_type'] ?? null) !== $deploymentType
                    || ($record['status'] ?? null) !== 'approved') {
                    continue;
                }

                $scopes = $record['approved_scopes'] ?? [];
                return is_array($scopes) ? array_values(array_unique(array_filter(
                    $scopes,
                    static fn ($scope): bool => is_string($scope)
                        && preg_match('/\\A[a-z][a-z0-9.*_-]{0,95}\\z/D', $scope) === 1,
                ))) : [];
            }

            return null;
        });
    }

    public function all(): array
    {
        return $this->store->synchronized(static function (array &$data): array {
            return array_map(static function (array $record): array {
                unset($record['public_key']);
                return $record;
            }, array_values($data['registrations']));
        });
    }
    public function registrationResponse(array $record): array
    {
        $receipt=['protocol'=>'yvsou-plugin-approval-v1','core_key_id'=>$this->coreKeyId(),'plugin_slug'=>$record['plugin_slug'],'plugin_key_id'=>$record['key_id'],'deployment_type'=>$record['deployment_type'],'status'=>$record['status'],'approved_scopes'=>$record['approved_scopes']??[],'issued_at'=>now()->timestamp];
        $secret=self::decode((string)config('plugins.core_signing_secret_key'));
        if($secret===null||strlen($secret)!==SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) throw new RuntimeException('Core registration signing key is not configured.');
        $public=sodium_crypto_sign_publickey_from_secretkey($secret);
        return ['registration'=>$receipt,'core_public_key'=>self::encode($public),'signature'=>self::encode(sodium_crypto_sign_detached(self::canonical($receipt),$secret))];
    }
    private function coreKeyId(): string
    {
        $secret=self::decode((string)config('plugins.core_signing_secret_key'));
        if($secret===null||strlen($secret)!==SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) throw new RuntimeException('Core registration signing key is not configured.');
        return substr(hash('sha256',sodium_crypto_sign_publickey_from_secretkey($secret)),0,32);
    }
    private function indexById(array $data,int $id): ?int { foreach($data['registrations'] as $i=>$r) if((int)$r['id']===$id) return $i; return null; }
    private function indexByKey(array $data,string $key): ?int { foreach($data['registrations'] as $i=>$r) if(($r['key_id']??null)===$key) return $i; return null; }
    private static function canonical(array $v): string { return json_encode($v,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR); }
    private static function encode(string $v): string { return rtrim(strtr(base64_encode($v),'+/','-_'),'='); }
    private static function decode(string $v): ?string { if($v===''||!preg_match('/\A[A-Za-z0-9_-]+\z/D',$v)) return null; $d=base64_decode(strtr($v,'-_','+/').str_repeat('=',(4-strlen($v)%4)%4),true); return is_string($d)?$d:null; }
}
