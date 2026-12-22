<?php
declare(strict_types=1);
namespace CoproFinance;

final class McpClient {
    private const PROTOCOL='2026-07-28';
    private const TOOL='propose_finance_corrections';
    private const MAX_RESPONSE=131072;

    public static function destinations(array $config): array {
        $allowed=[];
        foreach (($config['mcp_destinations']??[]) as $id=>$item) {
            if (!is_string($id) || !preg_match('/^[a-z][a-z0-9_-]{0,39}$/D',$id) || !is_array($item)) continue;
            $url=$item['url']??null;
            if (!is_string($url) || strlen($url)>512 || !filter_var($url,FILTER_VALIDATE_URL)) continue;
            $parts=parse_url($url);
            if (!$parts || array_intersect(['user','pass','query','fragment'],array_keys($parts))) continue;
            $local=$parts['scheme']==='http' && PHP_SAPI==='cli-server' && $parts['host']==='127.0.0.1';
            if ($parts['scheme']!=='https' && !$local) continue;
            $token=$item['token']??'';
            if (!is_string($token) || strlen($token)>2048 || preg_match('/[^\x21-\x7e]/',$token)) continue;
            $allowed[$id]=['label'=>plain($item['label']??$id,120),'url'=>$url,'token'=>$token];
        }
        return $allowed;
    }

    public static function corrections(#[\SensitiveParameter] array $destination,array $exercises): array {
        $result=self::request($destination,'tools/call',['name'=>self::TOOL,'arguments'=>['exercises'=>$exercises]]);
        $corrections=$result['structuredContent']['corrections']??null;
        ensure(is_array($corrections) && array_is_list($corrections) && count($corrections)<=100,
            'Les corrections renvoyées par le service MCP sont invalides.',502);
        return $corrections;
    }

    public static function test(#[\SensitiveParameter] array $destination): void {
        $params=[];
        $seen=[];
        for ($page=0;$page<3;$page++) {
            $result=self::request($destination,'tools/list',$params);
            $tools=$result['tools']??null;
            ensure(is_array($tools) && array_is_list($tools),'Le service MCP ne renvoie pas une liste d’outils valide.',502);
            foreach ($tools as $tool) if (($tool['name']??null)===self::TOOL) return;
            $cursor=$result['nextCursor']??null;
            if ($cursor===null) break;
            ensure(is_string($cursor) && strlen($cursor)<=1024 && !isset($seen[$cursor]),'Pagination MCP invalide.',502);
            $seen[$cursor]=true;
            $params=['cursor'=>$cursor];
        }
        throw new Problem(422,'Service joignable. L’outil de correction attendu par le portail est indisponible.');
    }

    public static function publicUrl(string $url): string {
        $valid=filter_var($url,FILTER_VALIDATE_URL);
        $parts=$valid?parse_url($url):false;
        ensure($parts && strtolower($parts['scheme'])==='https' && isset($parts['host']) &&
            !array_intersect(['user','pass','query','fragment'],array_keys($parts)),
            'Indiquez une URL HTTPS sans identifiants, paramètres ni fragment.');
        $host=strtolower($parts['host']);
        ensure(filter_var($host,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME) && preg_match('/\.[a-z][a-z0-9-]+$/D',$host),
            'Indiquez le nom de domaine public du service MCP.');
        $port=$parts['port']??443;
        ensure($port>=1 && $port<=65535,'Port MCP invalide.');
        return 'https://'.$host.($port!==443?':'.$port:'').($parts['path']??'/');
    }

    private static function request(#[\SensitiveParameter] array $destination,string $method,array $params): array {
        $params['_meta']=[
            'io.modelcontextprotocol/protocolVersion'=>self::PROTOCOL,
            'io.modelcontextprotocol/clientInfo'=>['name'=>'Copro Finance','version'=>require dirname(__DIR__).'/version.php'],
            'io.modelcontextprotocol/clientCapabilities'=>(object)[],
        ];
        $request=['jsonrpc'=>'2.0','id'=>1,'method'=>$method,'params'=>$params];
        $headers=['Content-Type: application/json','Accept: application/json, text/event-stream','Connection: close',
            'MCP-Protocol-Version: '.self::PROTOCOL,'Mcp-Method: '.$method];
        if ($method==='tools/call') $headers[]='Mcp-Name: '.self::TOOL;
        if ($destination['token']!=='') $headers[]='Authorization: Bearer '.$destination['token'];
        $payload=encode($request);
        ensure(strlen($payload)<=262144,'La sélection MCP est trop volumineuse.',413);
        $result=empty($destination['publicOnly'])?self::fromTrustedDestination($destination['url'],$headers,$payload):
            self::fromPublicDestination($destination['url'],$headers,$payload);
        ensure(($result['jsonrpc']??null)==='2.0' && ($result['id']??null)===1 && !isset($result['error']) &&
            is_array($result['result']??null) && ($result['result']['resultType']??'complete')==='complete' && empty($result['result']['isError']),
            'La demande MCP n’a pas abouti.',502);
        return $result['result'];
    }

    private static function fromPublicDestination(string $url,#[\SensitiveParameter] array $headers,string $payload): array {
        ensure(extension_loaded('curl'),'L’extension PHP cURL est nécessaire pour joindre cette destination.',503);
        $url=self::publicUrl($url);
        $host=parse_url($url,PHP_URL_HOST);
        $port=parse_url($url,PHP_URL_PORT)??443;
        $addresses=@gethostbynamel($host.'.');
        ensure(is_array($addresses) && $addresses!==[],'Aucune adresse IPv4 publique trouvée pour ce service MCP.',422);
        foreach ($addresses as $address) {
            ensure((bool)filter_var($address,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4|FILTER_FLAG_GLOBAL_RANGE),
                'La destination doit résoudre vers une adresse IPv4 publique.',422);
        }
        // Pin the checked address for this request while retaining hostname validation in TLS.
        $handle=curl_init($url);
        ensure($handle!==false,'La connexion MCP ne peut pas être ouverte.',502);
        $body='';
        $protocol=defined('CURLOPT_PROTOCOLS_STR')?[CURLOPT_PROTOCOLS_STR=>'https']:[CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS];
        $certificates=PHP_OS_FAMILY==='Windows' && defined('CURLSSLOPT_NATIVE_CA')?[CURLOPT_SSL_OPTIONS=>CURLSSLOPT_NATIVE_CA]:[];
        ensure(curl_setopt_array($handle,$protocol+$certificates+[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$payload,CURLOPT_HTTPHEADER=>$headers,
            CURLOPT_RESOLVE=>[$host.':'.$port.':'.$addresses[0]],CURLOPT_IPRESOLVE=>CURL_IPRESOLVE_V4,
            CURLOPT_PROXY=>'',CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>8,
            CURLOPT_WRITEFUNCTION=>static function($h,string $chunk) use(&$body): int {
                if (strlen($body)+strlen($chunk)>=self::MAX_RESPONSE) return 0;
                $body.=$chunk;
                return strlen($chunk);
            }]),'La connexion HTTPS MCP ne peut pas être configurée.',502);
        $ok=curl_exec($handle);
        $status=curl_getinfo($handle,CURLINFO_RESPONSE_CODE);
        $mime=strtolower(trim(explode(';',(string)curl_getinfo($handle,CURLINFO_CONTENT_TYPE))[0]));
        ensure($ok!==false && $status===200,'Connexion MCP refusée ou réponse incomplète. Vérifiez l’adresse, le certificat et le jeton.',502);
        if ($mime==='application/json') return self::message($body);
        ensure($mime==='text/event-stream','Format de réponse MCP inattendu.',502);
        $stream=fopen('php://memory','w+');
        try {
            fwrite($stream,$body);
            rewind($stream);
            return self::read($stream,$mime,microtime(true)+1,false);
        } finally {fclose($stream);}
    }

    private static function fromTrustedDestination(string $url,#[\SensitiveParameter] array $headers,string $payload): array {
        $context=stream_context_create(['http'=>['method'=>'POST','header'=>$headers,'content'=>$payload,
            'follow_location'=>0,'max_redirects'=>0,'ignore_errors'=>true,'timeout'=>6],
            'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]);
        $deadline=microtime(true)+8;
        // The PHP warning can contain the endpoint URL. Keep it out of logs and UI.
        $stream=@fopen($url,'rb',false,$context);
        ensure(is_resource($stream),'Le service MCP est indisponible.',502);
        try {
            $metadata=stream_get_meta_data($stream)['wrapper_data']??[];
            $status=$metadata[0]??'';
            ensure(preg_match('~^HTTP/\S+ 200(?:\s|$)~',$status)===1,'Le service MCP a refusé la demande.',502);
            $mime='';
            foreach ($metadata as $line) {
                if (stripos($line,'Content-Type:')===0) $mime=strtolower(trim(explode(';',substr($line,13))[0]));
            }
            ensure(in_array($mime,['application/json','text/event-stream'],true),'Format de réponse MCP inattendu.',502);
            return self::read($stream,$mime,$deadline);
        } finally {fclose($stream);}
    }

    private static function read($stream,string $mime,float $deadline,bool $network=true): array {
        $body='';$event=[];$size=0;
        while (!feof($stream)) {
            $remaining=$deadline-microtime(true);
            ensure($remaining>0 && $size<self::MAX_RESPONSE,'Délai ou taille limite de la réponse MCP dépassé.',502);
            $timeout=(int)ceil($remaining);
            if ($network) stream_set_timeout($stream,$timeout);
            $line=fgets($stream,self::MAX_RESPONSE-$size+1);
            if ($line===false) break;
            $size+=strlen($line);
            if ($mime==='application/json') {$body.=$line;continue;}
            $line=rtrim($line,"\r\n");
            if (str_starts_with($line,'data:')) $event[]=ltrim(substr($line,5),' ');
            if ($line==='' && $event) {
                $message=self::message(implode("\n",$event));
                if (isset($message['id'])) return $message;
                $event=[];
            }
        }
        ensure($mime==='application/json' && feof($stream) && $size<self::MAX_RESPONSE && microtime(true)<=$deadline,
            'Réponse MCP incomplète ou trop volumineuse.',502);
        return self::message($body);
    }

    private static function message(string $json): array {
        $message=json_decode($json,true,16);
        ensure(is_array($message),'Réponse MCP illisible.',502);
        return $message;
    }
}
