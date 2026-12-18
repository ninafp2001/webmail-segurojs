<?php
declare(strict_types=1);

/**
 * Datacenter / cloud / VPS / VPN / proxy (ISP, ORG, AS name).
 *
 * @return list<string>
 */
function anti_bot_datacenter_keywords(): array
{
    return [
        'amazon', 'amazonaws', 'amazon web services', 'aws ', 'ec2', 'elastic compute',
        'google cloud', 'google llc', 'gcp', 'googleusercontent', 'google cloud platform',
        'microsoft azure', 'azure', 'windows azure', 'microsoft corporation',
        'digitalocean', 'digital ocean', 'linode', 'akamai', 'akamaitechnologies',
        'oracle cloud', 'oracle corporation', 'oci',
        'ibm cloud', 'softlayer', 'rackspace', 'vultr', 'choopa',
        'hetzner', 'ovh', 'ovhcloud', 'scaleway', 'contabo', 'kamatera',
        'upcloud', 'hostinger', 'ionos', '1&1', 'strato', 'godaddy', 'namecheap',
        'alibaba cloud', 'aliyun', 'tencent cloud', 'huawei cloud',
        'cloudflare', 'cloudflare warp', 'fastly', 'incapsula', 'imperva', 'stackpath',
        'leaseweb', 'quadranet', 'psychz', 'servermania', 'colocrossing',
        'datacamp', 'datacenter', 'data center', 'vps', 'vpn', 'virtual private',
        'proxy', 'tor exit', 'tor-exit',
        'nordvpn', 'expressvpn', 'surfshark', 'mullvad', 'protonvpn', 'proton ag',
        'cyberghost', 'private internet access', 'ipvanish', 'windscribe', 'tunnelbear',
        'hidemyass', 'vyprvpn', 'purevpn', 'hotspot shield', 'urban vpn', 'opera vpn',
        'pia vpn', 'ivacy', 'atlas vpn', 'privatevpn', 'torguard', 'airvpn',
        'datapacket', 'm247', 'tzulo', 'frantech', 'buyvm',
        'netcup', 'netlify', 'heroku', 'render.com', 'fly.io', 'flyio', 'railway',
        'semrush', 'ahrefs', 'censys', 'shodan', 'binaryedge', 'zmap', 'masscan',
        'bright data', 'brightdata', 'luminati', 'oxylabs', 'smartproxy', 'iproyal',
        'netnut', 'rayobyte', 'packetstream', 'geonode', 'soax',
        'proxyrack', 'residential proxy', 'datacenter proxy',
        'tailscale', 'zerotier', 'wireguard', 'openvpn',
        'hetzner online', 'ovh sas', 'choopa llc', 'the constant company',
        'google-cloud', 'compute engine', 'lightsail',
    ];
}

/**
 * ASN cloud / CDN / VPN / proxy. Sem transit amplo (Cogent/HE).
 *
 * @return list<int>
 */
function anti_bot_blocked_asns(): array
{
    return array_values(array_unique([
        16509, 14618, 8987, 15169, 396982, 36040, 8075, 8068, 3598, 12076, 8069,
        13335, 209242, 132892, 54113, 394536, 14061, 63949, 20473, 53667,
        24940, 213230, 16276, 35540, 12876, 51167, 197540, 31898, 6142, 139070,
        36351, 13780, 45102, 37963, 132203, 136907, 60068, 212238, 9009,
        62240, 49981, 40676, 8100, 20454, 14576, 46606, 26347, 8560, 8972,
        47583, 202053, 61280, 21859, 43350, 60781, 28753, 13045, 16265,
        199524, 202425, 208091, 209854, 396356, 262287, 36459,
        16625, 20940, 35994, 32787, 15133, 22822, 19551, 12989, 20446,
    ]));
}

/**
 * User-Agent: bots, IA 2024–2026, scanners, automação.
 *
 * @return list<string>
 */
function anti_bot_ua_patterns(): array
{
    return [
        'bot\b', 'crawl', 'spider', 'slurp', 'archiver',
        'curl\/', 'wget\/', 'libcurl', 'python-requests', 'python-urllib', 'python\/',
        'aiohttp', 'httpx', 'java\/', 'go-http-client', 'okhttp', 'httpclient', 'libwww',
        'axios\/', 'postman', 'insomnia', 'httpie', 'scrapy', 'restsharp',
        'headless', 'phantomjs', 'selenium', 'webdriver', 'puppeteer',
        'playwright', 'chromedriver', 'geckodriver', 'nightmare', 'cypress',
        'zgrab', 'nikto', 'nmap', 'masscan', 'sqlmap', 'nuclei',
        'gptbot', 'oai-search', 'chatgpt-user', 'chatgpt', 'openai',
        'claudebot', 'anthropic', 'claude-web', 'claude-user',
        'cohere-ai', 'google-extended', 'googleother', 'google-inspectiontool',
        'adsbot-google', 'apis-google', 'mediapartners-google', 'feedfetcher-google',
        'storebot-google', 'google-safety', 'google-read-aloud', 'duplexweb-google',
        'googlebot', 'google-site-verification', 'googleproducer',
        'meta-webindexer', 'meta-externalfetcher', 'meta-externalagent',
        'amazonbot', 'imagesearchbot',
        'omgilibot', 'youbot', 'img2dataset', 'ai2bot', 'timpibot',
        'perplexitybot', 'bytespider', 'petalbot',
        'semrush', 'ahrefs', 'dotbot', 'rogerbot', 'mj12bot',
        'baiduspider', 'yandexbot', 'sogou', 'exabot',
        'facebookexternalhit', 'facebot', 'twitterbot', 'linkedinbot',
        'applebot', 'bingpreview', 'bingbot', 'msnbot', 'adidxbot',
        'duckduckbot', 'ia_archiver', 'webzio', 'brightbot',
        'dataforseo', 'serpapi', 'ccbot', 'diffbot', 'iaskspider',
        'phxbot', 'urlpreview',
        'discordbot', 'slackbot', 'telegrambot',
        'undetected', 'automation', 'electron\/', 'node-fetch', 'undici',
        'compatible;\s*$', '^java\/', '^ruby\/', '^php\/', '^perl',
        'cloudflare-alwaysonline', 'cloudflare-healthchecks',
        'uptimerobot', 'pingdom', 'statuscake', 'site24x7',
        'gtmetrix', 'pagespeed', 'chrome-lighthouse',
        'tiktokspider', 'bytedance',
        'yeti\/', 'seznambot', 'qwantify',
        'xai-bot', 'grokbot', 'deepseekbot',
        'mistralai', 'huggingface', 'togetherbot',
        'searchgpt', 'computer-use',
        'colly', 'mechanize', 'beautifulsoup',
        'nutch', 'heritrix',
    ];
}
