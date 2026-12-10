<?php

namespace App\Support;

/**
 * Nichos de produto para filtrar o que cada grupo recebe.
 * Classificação pelo título (sem acento, minúsculo, palavra inteira). Um produto pode ter vários nichos.
 *
 * 'include' = termos que colocam no nicho; 'exclude' = termos que impedem (ex.: "moto g" não é Automotivo).
 * Ajuste as listas aqui; depois rode `php artisan catalog:classify` para reclassificar o catálogo.
 */
class Niches
{
    public const LIST = [
        'informatica' => [
            'label' => 'Informática', 'icon' => 'bi-pc-display',
            'include' => ['notebook', 'computador', 'pc gamer', 'desktop', 'monitor', 'teclado', 'mouse', 'mousepad', 'ssd', 'hd externo', 'hd interno', 'nvme', 'memoria ram', 'ddr4', 'ddr5', 'processador', 'ryzen', 'intel core', 'placa mae', 'placa de video', 'rtx', 'geforce', 'radeon', 'gabinete', 'fonte atx', 'water cooler', 'cooler', 'impressora', 'multifuncional', 'ecotank', 'roteador', 'repetidor wifi', 'webcam', 'pendrive', 'pen drive', 'hub usb', 'cabo hdmi', 'nobreak', 'estabilizador', 'macbook', 'chromebook', 'tablet', 'ipad', 'mesa digitalizadora', 'microfone condensador', 'switch de rede'],
            'exclude' => ['monitor de bebe', 'monitor cardiaco', 'monitor de pressao', 'nintendo switch'],
        ],
        'gamer' => [
            'label' => 'Gamer', 'icon' => 'bi-controller',
            'include' => ['gamer', 'gaming', 'rgb', 'headset', 'teclado mecanico', 'mouse gamer', 'cadeira gamer', 'mesa gamer', 'playstation', 'ps5', 'ps4', 'xbox', 'nintendo', 'nintendo switch', 'controle joystick', 'joystick', 'dualsense', 'console', 'placa de video', 'rtx', 'geforce', 'radeon', 'monitor 144hz', '165hz', '240hz', 'jogo para', 'steam', 'volante logitech'],
            'exclude' => [],
        ],
        'celulares' => [
            'label' => 'Celulares e acessórios', 'icon' => 'bi-phone',
            'include' => ['smartphone', 'celular', 'iphone', 'galaxy', 'moto g', 'motorola', 'xiaomi', 'redmi', 'poco', 'realme', 'carregador', 'power bank', 'carregador portatil', 'capinha', 'capa para celular', 'pelicula', 'cabo usb-c', 'cabo lightning', 'smartwatch', 'relogio inteligente', 'apple watch', 'galaxy watch', 'mi band', 'airpods', 'fone bluetooth', 'fone sem fio'],
            'exclude' => ['galaxy tab'],
        ],
        'tv_audio' => [
            'label' => 'TV e áudio', 'icon' => 'bi-tv',
            'include' => ['smart tv', 'televisao', 'tv led', 'tv 4k', 'soundbar', 'home theater', 'caixa de som', 'caixa bluetooth', 'fone de ouvido', 'headphone', 'jbl', 'echo dot', 'alexa', 'chromecast', 'fire tv', 'roku', 'projetor', 'receptor', 'tv box', 'amplificador'],
            'exclude' => [],
        ],
        'smart_home' => [
            'label' => 'Casa inteligente e segurança', 'icon' => 'bi-shield-lock',
            'include' => ['camera de seguranca', 'camera inteligente', 'camera ip', 'camera wifi', 'camera 360', 'fechadura digital', 'fechadura eletronica', 'campainha', 'video porteiro', 'alarme', 'sensor de presenca', 'lampada inteligente', 'tomada inteligente', 'interruptor inteligente', 'echo dot', 'alexa', 'google nest', 'intelbras', 'tapo', 'smart home'],
            'exclude' => [],
        ],
        'casa_moveis' => [
            'label' => 'Casa e móveis', 'icon' => 'bi-house',
            'include' => ['sofa', 'cama', 'colchao', 'box casal', 'guarda-roupa', 'guarda roupa', 'armario', 'mesa de jantar', 'mesa de centro', 'escrivaninha', 'mesa para computador', 'cadeira', 'poltrona', 'estante', 'rack', 'painel para tv', 'comoda', 'criado-mudo', 'criado mudo', 'sapateira', 'prateleira', 'nicho', 'tapete', 'cortina', 'persiana', 'luminaria', 'lustre', 'travesseiro', 'jogo de cama', 'edredom', 'lencol', 'toalha', 'organizador', 'cabideiro', 'espelho', 'quadro decorativo', 'vaso sanitario', 'torneira', 'chuveiro', 'fechadura', 'lampada', 'moveis', 'banqueta', 'puff'],
            'exclude' => ['cadeira de rodas', 'cadeira de praia', 'cadeirinha', 'cama elastica', 'cama de gato', 'cama pet', 'cama para cachorro'],
        ],
        'eletrodomesticos' => [
            'label' => 'Eletrodomésticos', 'icon' => 'bi-plug',
            'include' => ['geladeira', 'refrigerador', 'freezer', 'fogao', 'cooktop', 'micro-ondas', 'microondas', 'maquina de lavar', 'lava e seca', 'lavadora', 'lava-loucas', 'lava loucas', 'air fryer', 'airfryer', 'fritadeira', 'liquidificador', 'batedeira', 'mixer', 'processador de alimentos', 'cafeteira', 'espresso', 'chaleira eletrica', 'aspirador', 'robo aspirador', 'ventilador', 'ar condicionado', 'ar-condicionado', 'climatizador', 'purificador', 'panela eletrica', 'panela de pressao eletrica', 'sanduicheira', 'grill', 'ferro de passar', 'forno eletrico', 'forno de embutir', 'depurador', 'coifa', 'bebedouro', 'adega'],
            'exclude' => ['lavadora de alta pressao', 'pote', 'marmita'],
        ],
        'cozinha' => [
            'label' => 'Cozinha e utilidades', 'icon' => 'bi-cup-hot',
            'include' => ['panela', 'jogo de panelas', 'frigideira', 'pote', 'marmita', 'faqueiro', 'faca', 'talheres', 'copo', 'caneca', 'garrafa termica', 'garrafa', 'assadeira', 'forma de bolo', 'tabua', 'escorredor', 'utensilios', 'pote hermetico', 'tupperware', 'lancheira'],
            'exclude' => ['panela eletrica', 'panela de pressao eletrica'],
        ],
        'beleza' => [
            'label' => 'Beleza e cuidados', 'icon' => 'bi-stars',
            'include' => ['perfume', 'colonia', 'desodorante', 'shampoo', 'condicionador', 'mascara capilar', 'serum', 'oleo capilar', 'creme', 'hidratante', 'protetor solar', 'maquiagem', 'batom', 'base liquida', 'rimel', 'paleta de sombras', 'secador de cabelo', 'chapinha', 'prancha alisadora', 'escova secadora', 'modelador', 'barbeador', 'aparador', 'depilador', 'kerastase', 'la roche', 'vichy', 'loreal', 'natura', 'o boticario', 'boticario', 'dermocosmetico', 'skincare'],
            'exclude' => [],
        ],
        'moda' => [
            'label' => 'Moda e acessórios', 'icon' => 'bi-bag',
            'include' => ['camiseta', 'camisa', 'polo', 'calca', 'bermuda', 'short', 'vestido', 'saia', 'blusa', 'jaqueta', 'moletom', 'casaco', 'tenis', 'sapato', 'sandalia', 'chinelo', 'bota', 'bolsa', 'carteira', 'mochila', 'mala de viagem', 'mala', 'relogio', 'oculos', 'bone', 'cueca', 'meia', 'pijama', 'biquini'],
            'exclude' => ['relogio inteligente', 'smartwatch', 'mochila para notebook'],
        ],
        'ferramentas' => [
            'label' => 'Ferramentas e construção', 'icon' => 'bi-tools',
            'include' => ['furadeira', 'parafusadeira', 'serra', 'esmerilhadeira', 'lixadeira', 'jogo de ferramentas', 'kit ferramentas', 'chave de fenda', 'alicate', 'trena', 'nivel a laser', 'lavadora de alta pressao', 'karcher', 'wap', 'compressor', 'soprador', 'martelo', 'escada', 'tinta', 'makita', 'dewalt', 'vonder', 'tramontina pro'],
            'exclude' => [],
        ],
        'automotivo' => [
            'label' => 'Automotivo', 'icon' => 'bi-car-front',
            'include' => ['automotivo', 'veicular', 'para carro', 'para moto', 'pneu', 'som automotivo', 'modulo amplificador', 'taramps', 'alto-falante', 'central multimidia', 'capacete', 'oleo de motor', 'aro', 'calota', 'gps', 'camera de re', 'aspirador automotivo', 'carregador veicular'],
            'exclude' => ['moto g', 'motorola'],
        ],
        'infantil' => [
            'label' => 'Bebê e infantil', 'icon' => 'bi-balloon',
            'include' => ['bebe', 'infantil', 'crianca', 'fralda', 'carrinho de bebe', 'cadeirinha', 'berco', 'mamadeira', 'brinquedo', 'lego', 'boneca', 'pelucia', 'quebra-cabeca', 'hot wheels', 'monitor de bebe'],
            'exclude' => [],
        ],
        'pet' => [
            'label' => 'Pet', 'icon' => 'bi-heart',
            'include' => ['pet', 'racao', 'cachorro', 'caes', 'gato', 'areia sanitaria', 'coleira', 'arranhador', 'comedouro', 'cama pet', 'petisco'],
            'exclude' => [],
        ],
        'esporte' => [
            'label' => 'Esporte e suplementos', 'icon' => 'bi-bicycle',
            'include' => ['creatina', 'whey', 'suplemento', 'proteina', 'pre-treino', 'academia', 'haltere', 'anilha', 'kettlebell', 'esteira', 'bicicleta', 'bike', 'patinete', 'yoga', 'tapete de yoga', 'corda de pular', 'bola de futebol', 'chuteira', 'garrafa squeeze', 'barra fixa'],
            'exclude' => ['bicicleta ergometrica infantil'],
        ],
        'mercado' => [
            'label' => 'Mercado e bebidas', 'icon' => 'bi-basket',
            'include' => ['cafe em', 'cafe torrado', 'capsula', 'chocolate', 'leite', 'achocolatado', 'biscoito', 'sabao', 'lava roupas', 'detergente', 'amaciante', 'papel higienico', 'cerveja', 'vinho', 'whisky', 'vodka', 'refrigerante', 'agua mineral', 'azeite', 'arroz', 'feijao'],
            'exclude' => [],
        ],
    ];

    public static function labels(): array
    {
        return array_map(fn ($n) => $n['label'], self::LIST);
    }

    public static function normalize(string $text): string
    {
        $text = mb_strtolower($text);
        $text = strtr($text, [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'ê' => 'e', 'è' => 'e', 'í' => 'i', 'î' => 'i',
            'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n',
        ]);
        return ' ' . preg_replace('/[^a-z0-9]+/', ' ', $text) . ' ';
    }

    /** Palavra/frase inteira, aceitando plural simples (camiseta → camisetas, pote → potes). */
    protected static function has(string $haystack, string $term): bool
    {
        $needle = trim(self::normalize($term));
        return $needle !== '' && preg_match('/ ' . preg_quote($needle, '/') . '(?:s|es)? /', $haystack) === 1;
    }

    /** @return string[] chaves dos nichos do produto */
    public static function classify(string $title, ?string $category = null): array
    {
        $text = self::normalize($title . ' ' . (string) $category);
        $out = [];
        foreach (self::LIST as $key => $niche) {
            foreach ($niche['exclude'] as $term) {
                if (self::has($text, $term)) {
                    continue 2;
                }
            }
            foreach ($niche['include'] as $term) {
                if (self::has($text, $term)) {
                    $out[] = $key;
                    break;
                }
            }
        }
        return $out;
    }
}
