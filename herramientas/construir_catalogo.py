#!/usr/bin/env python3
"""Construye inc/catalogo/abierto.ndjson desde las descargas oficiales de Open Food Facts y proyectos hermanos.

No inventa datos: solo copia, limpia y clasifica. Lo que la fuente no dice queda en null.
Uso: python3 herramientas/construir_catalogo.py CARPETA_CON_TSV SALIDA.ndjson FECHA_DEL_CORTE
La carpeta contiene chile.tsv (alimentos), beauty.tsv, products.tsv y petfood.tsv: las filas de cada
descarga con país Chile o código 780 (prefijo GS1 de Chile), con su cabecera original.
Descargas: https://openfoodfacts-ds.s3.eu-west-3.amazonaws.com/en.open{food,beauty,products,petfood}facts.org.products.csv.gz
"""
import collections, csv, html, json, os, re, sys, unicodedata

csv.field_size_limit(10 ** 9)

FUENTES = [
    ('chile.tsv', 'Open Food Facts', 'https://world.openfoodfacts.org/product/'),
    ('beauty.tsv', 'Open Beauty Facts', 'https://world.openbeautyfacts.org/product/'),
    ('products.tsv', 'Open Products Facts', 'https://world.openproductsfacts.org/product/'),
    ('petfood.tsv', 'Open Pet Food Facts', 'https://world.openpetfoodfacts.org/product/'),
]

# (rubro, categoría, raíces en español e inglés). Gana la palabra que aparece primero en el nombre:
# en español el sustantivo principal va adelante («galletas de chocolate», «chocolate con leche»).
REGLAS = [(r, c, re.compile(r'\b(?:' + p + ')')) for r, c, p in [
    ('Lácteos y huevos', 'yogur', r'yog[hu]*urt?|yoghourt|yogurt|yoghurt|skyr|kefir|leche cultivada|uno al dia|chamyto|yogu'),
    ('Lácteos y huevos', 'queso', r'quesos?\b|quesillo|cheeses?\b|mozz?arell?a|gouda|ricott?a|parmesano|camembert|brie\b|bocconcini|provoleta|feta\b|reggianito'),
    ('Lácteos y huevos', 'mantequilla y margarina', r'mantequillas?(?! de mani)|margarinas?|butters?\b|manteca'),
    ('Lácteos y huevos', 'crema', r'crema (?:de leche|liquida|espesa|larga vida|para batir|acida|chantilly|bolsa|lonco|colun|soprole|uht|light)|cremas? *$|creams?\b'),
    ('Lácteos y huevos', 'leche', r'leches?\b(?! de coco| de almendra| condensada| evaporada)|milks?\b|bebida lactea|dairy drink'),
    ('Lácteos y huevos', 'huevos', r'huevos? (?:de gallina|blancos?|color|extra|grandes?|medianos?|campo|libres?|de campo)|^huevos?\b|eggs\b|claras? de huevo'),
    ('Lácteos y huevos', 'postre lácteo', r'flan\b|semola con leche|arroz con leche|leche asada|postres?\b|desserts?\b|mousse|panna cotta|manjarate|1 ?\+ ?1'),
    ('Despensa', 'leche condensada y evaporada', r'leche (?:condensada|evaporada)|condensed milk|evaporated milk'),
    ('Despensa', 'manjar y untables', r'manjar\b|dulce de leche|milk jam|mantequilla de mani|peanut butter|nutella|crema de (?:avellanas?|mani|cacao)|untables?\b|spreads?\b|pasta de mani|tahini|hummus'),
    ('Despensa', 'mermelada y miel', r'mermeladas?|jams?\b|miel(?:es)?\b|honey'),
    ('Despensa', 'aceite y vinagre', r'aceites?\b|azeites?\b|vinagres?|aceto|olive oils?|(?:vegetable )?oils?\b|vinegars?|limoneta'),
    ('Despensa', 'arroz', r'arroz\b|arroces|rices?\b|risotto'),
    ('Despensa', 'pastas', r'pastas?\b(?! de)|spagh?ett?i|espagueti|tallarin(?:es)?|fett?uc+ini|fett?uc+ine|corbat(?:as|itas)|espirales?|quifaros?|rigat(?:i|oni)|penne|lasag|lasan|ravioli?e?s?|noodles?|fideos?|mostacciol?i|canelones|gnocchi|noquis|macarron(?:es)?|ramen|cabellos? de angel|capellett?i'),
    ('Despensa', 'legumbres y granos', r'lentejas?|porotos?|garbanzos?|arvejas? partidas|quinoa|quinua|legumbres?|legumes?|mote\b|cous ?cous|chuchoca|trigo\b|soya texturizada|carne vegetal|carne de soya'),
    ('Despensa', 'harina y repostería', r'harinas?|polvos? de horne|levadura|maicena|polenta|premezcla|bicarbonato|flours?\b|cobertura|chips de chocolate|esencia|pan rallado|fecula|almidon|cacao|cocoa|coco rallado|chuno|baking'),
    ('Despensa', 'azúcar y endulzantes', r'azucar(?! ligera)\b|endulzantes?|stevia|sucralosa|alulosa|sweeteners?|sugars?\b|eritritol|xilitol|tagatosa|chancaca'),
    ('Despensa', 'salsas y aderezos', r'salsas?\b|ketchup|catsup|mayonn?es?as?|mayo\b|veganesa|mostazas?|mustards?|sauces?\b|pesto|aderezos?|dressings?|aji\b|chimichurri|guacamole|chutney|pebre|tuco\b|pomarola|pasta de (?:aji|tomate)|concentrado de tomate|sriracha'),
    ('Despensa', 'sal, caldos y condimentos', r'sal(?: |$)(?:de|marina|fina|gruesa|rosada|lobos|parrillera|himalaya)?|caldos?\b|condimentos?|alinos?|oregano|merken|merquen|pimienta|comino|curcuma|canela|spices?|curry|sazonador|sofrito|adobo|ajo en polvo|paprika|laurel|especias?|broths?|seasonings?|pimenton molido'),
    ('Despensa', 'sopas, cremas y purés', r'sopas?\b|soups?\b|sopa\w+|crema (?:de )?(?:esparragos|choclo|champinones|zapallo|verduras|pollo|tomate)|pure\b|pures\b|consome'),
    ('Despensa', 'conservas', r'conservas?|tomates? (?:en cubos|pelados?|enteros?|natural|triturad)|duraznos? en|pina en|palmitos?|aceitunas?|olives?\b|pickles?|pepinillos?|alcaparras?|choclo en|alcachofas?|chucrut|coctel de frutas?|canned|pina rodajas|esparragos?|champinones?'),
    ('Despensa', 'platos preparados', r'lasana|platos? preparados?|meals?\b|empanadas?|sandwich(?:es)?\b|wraps?\b|sushi|ensaladas?|salads?\b|tortilla de papas?|humitas?|pastel de|charquican|cazuela|burritos?|ceviche'),
    ('Desayuno y café', 'cereales y avena', r'cerea(?:l|les)\b|granolas?|avenas?\b|muesli|corn ?flakes|hojuelas|cereals?\b|oats?\b|oatmeal|chocapic|zucaritas|trix\b|milo cereal|quaker|chia\b|linaza|salvado|chococrispis|fitness'),
    ('Desayuno y café', 'café', r'cafes?\b|coffees?|nescafe|capp?uc+ino|espresso|latte\b|mokacc?ino|ecco\b'),
    ('Desayuno y café', 'té, mate e infusiones', r'te\b(?: |$)|tes\b|yerba|mate\b|infusion(?:es)?|manzanilla|teas?\b|matcha|hierbas?|boldo|rooibos|menta\b|kombucha'),
    ('Desayuno y café', 'saborizantes para leche', r'milo\b|cola ?cao|chocolate en polvo|saborizante|nesquik'),
    ('Dulces y snacks', 'galletas', r'galletas?|galleton(?:es)?|cookies?|biscuits?|obleas?|wafers?|barquillos?|crackers?|soda\b|tritones?|triton|oreo|champana'),
    ('Dulces y snacks', 'alfajores y bizcochos', r'alfajor(?:es)?|queques?|brownies?|muffins?|bizcoch(?:os?|uelos?)|cakes?\b|kuchen|tortas?\b|pan de pascua|cuchufli|berlin|donuts?|rollos?|chilenitos?|panettone'),
    ('Dulces y snacks', 'chocolates', r'chocolates?\b|bombon(?:es)?|bitter\b|trufas?|chocman|sahne|trencito|super ?8|kit ?kat|snickers'),
    ('Dulces y snacks', 'caramelos y gomitas', r'caramelos?|gomitas?|chicles?|dulces?\b|calugas?|candy|candies|marshmallows?|malvas?|masticables?|chewing|gummi|pastillas?|frugele|mentas?|turron(?:es)?|confite|jell(?:y|ies)|gums?\b|regaliz'),
    ('Dulces y snacks', 'barras', r'bar(?:ra|ras|rita|ritas|s)?\b'),
    ('Dulces y snacks', 'papas fritas y salados', r'papas? (?:fritas?|frita|corte|hilo|rustica|chip|sabor|artesanal|duquesa)|papas\b|chips?\b|nachos?|ramitas|suflitos?|cheezels|snacks?\b|crisps?\b|doritos|cheetos|pretzels?|souff?les?|tortilla chips|popcorn|cabritas|palomitas|gatolate|kryzpo|pringles|lays|chicharron|puffs?'),
    ('Dulces y snacks', 'frutos secos', r'mani(?:es)?\b|almendras?|nue(?:z|ces)|pistachos?|frutos secos|avellanas?|castanas? de caju|cajues?|pasas\b|peanuts?|nuts?\b|almonds?|mix (?:de )?(?:frutos|nueces|semillas)|semillas?|maravilla pelada|cranberr|arandanos? deshid|ciruelas? (?:secas?|deshid)|trail mix|datiles|cashews?|fruta deshid|huesillos?|dried fruits?'),
    ('Dulces y snacks', 'gelatina y postres en polvo', r'jaleas?|gelatinas?|budin|compotas?|pure de frutas?|colados?'),
    ('Bebidas', 'jugos y néctares', r'jugos?|nect[ae]r(?:es)?|zumos?|juices?|limonadas?|nectars?|smoothies?|zuko|livean|refrescos?|sprim|tang\b|pulpas?|naranjada'),
    ('Bebidas', 'aguas', r'aguas?\b|(?:mineral |spring )?waters?\b|cachantun|benedictino'),
    ('Bebidas', 'bebidas vegetales', r'bebida (?:de |vegetal|a base de )(?:almendras?|avena|soya|arroz|coco|vegetal)?|plant based milk|leche de (?:almendras?|coco)|not ?milk|almond milk|bebida vegetal|alimento liquido de'),
    ('Bebidas', 'energéticas e isotónicas', r'bebidas? energ\w+|energetic[ao]s?|energizantes?|energy|red ?bull|monster|isotonic[ao]s?|gatorade|powerade|score\b|sports? drinks?|bebidas? deportivas?'),
    ('Bebidas', 'gaseosas', r'bebidas?\b|coca ?colas?|coca\b|fanta|sprite|pepsi|bilz|pap\b|ginger ale|kem\b|crush|canada dry|seven ?up|7 ?up|tonicas?|sodas?\b|gaseosas?|soft drinks?|colas?\b|limon soda|schweppes|inca kola|beverages?'),
    ('Vinos, cervezas y licores', 'vino', r'vinos?\b|cabernet|carm[ei]nere|merlot|sauvignon|chardonnay|syrah|pinot|malbec|espumante|wines?\b|vin(?:s)?\b|rose\b|reserva\b|gran reserva|carignan|brut|champagne|riesling|vino|ensamblaje|late harvest|moscato|sangria'),
    ('Vinos, cervezas y licores', 'cerveza', r'cervezas?|beers?\b|lager|ale\b|ipa\b|pilsen|stout|cristal\b|escudo|kunstmann'),
    ('Vinos, cervezas y licores', 'licores', r'piscos?|ron\b|whisk[ey]+|vodka|gin\b|tequila|licor(?:es)?|sour\b|aperitivos?|sidras?|ciders?|jagermeister|cocktails?|spirits?|amaretto'),
    ('Panadería', 'pan', r'pan(?:es|ecillos?|cito)?\b|marraquetas?|hallullas?|breads?\b|baguettes?|ciabatta|tostadas?|toasts?|prepizzas?|masas?\b|bagels?|croissants?|brioches?|frica\b|bollos?|tapaditos|grisines|tortillas?\b|pitas?\b|arepas?|croutons|crutones|dobladitas?'),
    ('Carnes y embutidos', 'jamón y embutidos', r'jamon(?:es)?|salchich(?:as?|on)|vienesas?|longanizas?|choricillos?|chorizos?|salames?|salami|mortadelas?|pates?\b|tocinos?|prosciutt?o|hams?\b|sausages?|pepperoni|arrollado|embutidos?|prietas?|cecinas?|bacon|serrano|pastrami|panceta|jerky|charqui|fiambres?|queso de cabeza'),
    ('Carnes y embutidos', 'pollo y pavo', r'pollos?|pavos?\b|pechugas?|trutros?|chickens?|turkeys?|nuggets?|alitas|gallina'),
    ('Carnes y embutidos', 'vacuno y cerdo', r'carnes?\b|vacuno|cerdo|lomos?\b|posta\b|churrascos?|costillar|asado|beef|porks?|meats?|molida|hamburguesas?|burgers?\b|albondigas?|not ?burger|chuletas?|pulled|anticuchos?|filete de res|entrana|cordero|sobrecostilla|pernil|costillas?'),
    ('Pescados y mariscos', 'pescados y mariscos', r'atun(?:es)?|jurel(?:es)?|salmon(?:es)?|sardinas?|merluza|pescados?|mariscos?|camaron(?:es)?|choritos?|cholgas?|machas|surimi|tunas?\b|fish(?:es)?|seafoods?|almejas?|reineta|tilapia|caballa|anchoas?|kanikama|pulpo|ostion(?:es)?|calamar(?:es)?|sardines?|trucha|algas?|nori\b|cochayuyo|shrimps?|locos\b'),
    ('Congelados', 'helados', r'helados?|ice ?creams?|cassatas?|paletas?|sorbetes?|bresler|savory|gelato|magnum|frozen'),
    ('Congelados', 'pizzas', r'pizzas?'),
    ('Frutas y verduras', 'verduras', r'verduras?|espinacas?|brocolis?|zanahorias?|choclos?|arvejas?|habas?|papas? pre ?fritas?|tomates?|cebollas?|lechugas?|repollo|coliflor|zapallos?|vegetables?|primavera|kale|acelgas?|betarragas?|porotos? verdes?|apio|pepinos?|pimenton(?:es)?|ajos?\b|tofu|rucula|mix verde|hortalizas?|corn\b|peas\b|camotes?'),
    ('Frutas y verduras', 'frutas', r'frutas?|frutillas?|arandanos?|frambuesas?|manzanas?|platanos?|naranjas?|mangos?|berries|pinas?\b|duraznos?|paltas?|uvas?|kiwis?|limon(?:es)?|ciruelas?|moras?\b|cerezas?|blueberr\w+|fruits?|peras?\b|acai|maqui|papayas?|damascos?|sandia'),
    ('Suplementos', 'proteínas y suplementos', r'proteinas?|whey|creatina|creatine|suplementos?|vitaminas?|colageno|collagen|bcaa|protein\b|prote\b|supplements?|multivitaminic\w*|magnesio|omega 3|ensure|pre ?(?:workout|entreno)|glutamina|gainer|aminoacid\w*|capsulas?'),
    ('Bebé', 'alimentación infantil', r'formula (?:infantil|lactea)|picarones bebe|baby foods?|papillas?|nestum|cerelac|nan\b|nido\b|similac'),
]]
REGLAS_PERSONAL = [('Cuidado personal', c, re.compile(r'\b(?:' + p + ')')) for c, p in [
    ('cuidado del pelo', r'sh?ampoo|champu|acondicionador|conditioner|hair|capilar|pelo|cabello|rizos|keratin'),
    ('higiene bucal', r'pasta de dientes|dental|colgate|toothpastes?|enjuague|mouthwash|cepillo|pepsodent|bucal|dentifric|oral ?b'),
    ('desodorante', r'desodorante|deodorants?|antitranspirante|antiperspirant|deo\b|roll ?on'),
    ('jabón y ducha', r'jabon|soaps?|gel de ducha|shower|body wash|jabon liquido|bano'),
    ('protección solar', r'solar|sunscreen|suncare|fps|spf|sun\b|bloqueador'),
    ('crema y piel', r'crema|cream|locion|lotion|hidratante|facial|serum|moistur\w*|balsamo|balm|micelar|limpiador|skin|face|labial|corporal|body'),
    ('perfume y maquillaje', r'perfume|colonia|eau de|makeup|maquillaje|mascara|esmalte|lipstick|fragrance|parfum'),
    ('higiene íntima y pañales', r'toallas?|toallitas|protectores? diarios|tampon|panal|diapers?|intim'),
]]
REGLAS_HOGAR = [('Limpieza y hogar', c, re.compile(r'\b(?:' + p + ')')) for c, p in [
    ('lavado de ropa', r'detergente|suavizante|quitamanchas|laundry|ropa'),
    ('lavaloza', r'lavaloza|lavavajilla|dishwash|quix'),
    ('limpieza', r'cloro|desinfectante|limpia\w*|cleaners?|clorox|lysol|antigrasa|cera\b|desodorante ambiental|lysoform'),
    ('papel', r'papel|servilletas?|toalla|confort|panuelos'),
]]
RESTO = {'products.tsv': ('Limpieza y hogar', 'otros del hogar'), 'beauty.tsv': ('Cuidado personal', 'otros de cuidado personal'), 'petfood.tsv': ('Mascotas', 'alimento para mascotas')}


def norm(t):
    t = unicodedata.normalize('NFD', (t or '').lower())
    t = ''.join(c for c in t if not unicodedata.combining(c))
    return re.sub(r'\s+', ' ', re.sub(r"[^a-z0-9%+.,]+", ' ', t.replace("'", ''))).strip()


def ean_valido(c):
    if not re.fullmatch(r'\d{8}|\d{12,14}', c) or len(set(c)) == 1:
        return False
    d = [int(x) for x in c]
    k = d.pop()
    return (10 - sum(n * (3 if i % 2 == 0 else 1) for i, n in enumerate(reversed(d))) % 10) % 10 == k


def codigo_interno(c):
    """Códigos que cada tienda asigna por su cuenta (granel, balanza): no identifican un producto entre tiendas."""
    if len(c) == 8:
        return c[0] in '02'
    g = c.zfill(14)[1:]
    return g[0] == '2' or g[:2] in ('02', '04', '05', '98', '99') or g.startswith('000000')


NUM = r'(\d+(?:[.,]\d+)?)'
UNI = r'(kilogramos?|kilos?|kgs?|gramos?|grs?|g|mililitros?|ml|cm3|cc|cl|litros?|lts?|l)\b'


def numero(s):
    if re.fullmatch(r'\d{1,2}[.,]\d{3}', s) and not s.startswith('0'):
        return None  # «1.000» puede ser mil o uno: no se adivina
    return float(s.replace(',', '.'))


def cantidad(texto):
    """Devuelve (contenido por unidad, unidad, unidades) o None si el texto no lo dice con claridad."""
    t = norm(texto)
    if not t:
        return None
    unid, m = 1, re.search(r'\b(\d{1,3}) ?x ?' + NUM + r' ?' + UNI, t)
    if m:
        unid, n, u = int(m.group(1)), m.group(2), m.group(3)
    else:
        todos = re.findall(NUM + r' ?' + UNI, t)
        if len(todos) == 0:
            m = re.search(r'\b(\d{1,3}) ?(?:unidades|unidad|unid|uni|un|uds?|u|capsulas|sobres|bolsitas|piezas|comprimidos|tabletas)\b', t)
            return (int(m.group(1)), 'un', 1) if m and int(m.group(1)) > 0 else None
        distintos = set(todos)
        if len(distintos) > 1:
            return None
        n, u = todos[0]
    n = numero(n)
    if n is None:
        return None
    if u[0] == 'k':
        n, u = n * 1000, 'g'
    elif u[0] == 'g':
        u = 'g'
    elif u == 'cl':
        n, u = n * 10, 'ml'
    elif u[0] == 'l':
        n, u = n * 1000, 'ml'
    else:
        u = 'ml'
    n = int(round(n))
    return (n, u, unid) if 1 <= n <= 30000 and 1 <= unid <= 200 else None


def limpiar(t):
    t = html.unescape(html.unescape(t or ''))
    t = re.sub(r'<[^>]*>|[\x00-\x1f\u200b-\u200f\ufeff\ufffd]', ' ', t)
    return re.sub(r'\s+', ' ', t).strip(' .,;:-–|*_"“”')


def titulo(t):
    letras = [c for c in t if c.isalpha()]
    if letras and (all(c.isupper() for c in letras) or all(c.islower() for c in letras)):
        t = t.lower()
        t = t[:1].upper() + t[1:]
    return t


def clasificar(nombre, etiquetas, archivo):
    reglas = {'beauty.tsv': REGLAS_PERSONAL, 'products.tsv': REGLAS_HOGAR + REGLAS_PERSONAL}.get(archivo, REGLAS)
    if archivo == 'petfood.tsv':
        return RESTO[archivo]
    def primera(t):
        mejor = None
        for r, c, p in reglas:
            m = p.search(t)
            # Empate en la posición: gana la expresión más larga («leche condensada» sobre «leche»)
            if m and m.group(0).strip() and (mejor is None or (m.start(), -len(m.group(0))) < mejor[0]):
                mejor = ((m.start(), -len(m.group(0))), (r, c))
        return mejor and mejor[1]
    n = norm(nombre)
    r = primera(re.sub(r'\bsabor(?:es)?(?: a)? \w+', ' ', n))
    if r:
        return r
    for e in reversed([x for x in etiquetas.split(',') if x]):  # de la más específica a la más general
        r = primera(norm(e.split(':', 1)[-1]))
        if r:
            return r
    return primera(n) or RESTO.get(archivo, ('Por clasificar', 'por clasificar'))


def main(carpeta, salida, corte):
    filas, fuera = [], collections.Counter()
    for archivo, fuente, base in FUENTES:
        with open(os.path.join(carpeta, archivo), encoding='utf-8', errors='replace') as f:
            for r in csv.DictReader(f, delimiter='\t', quoting=csv.QUOTE_NONE):
                c = r['code'].strip()
                if not ean_valido(c):
                    fuera['código inválido'] += 1; continue
                if codigo_interno(c):
                    fuera['código interno de tienda'] += 1; continue
                nombre = titulo(limpiar(r['product_name']))
                if len(re.findall(r'[^\W\d_]', nombre)) < 3:
                    fuera['sin nombre'] += 1; continue
                marca = limpiar(re.split(r'[,;]', r.get('brands') or r.get('brands_en') or r.get('brands_tags') or '')[0])
                marca = re.sub(r'^(xx|en|es|fr):', '', marca)
                filas.append(dict(ean=c, nombre=nombre[:160], marca=marca[:80], cant=r.get('quantity') or '', etiquetas=r.get('categories_tags') or '', archivo=archivo, fuente=fuente, url=base + c))
    # Una sola escritura por marca: la más usada («COLUN» y «Colun» son la misma)
    clave = lambda m: re.sub(r'[^a-z0-9]', '', norm(m))
    formas = collections.defaultdict(collections.Counter)
    for p in filas:
        if clave(p['marca']):
            formas[clave(p['marca'])][p['marca']] += 1
    oficial = {k: max(v.items(), key=lambda x: (x[1], not x[0].isupper(), not x[0].islower(), x[0]))[0] for k, v in formas.items()}
    # Marca ausente pero escrita en el nombre («Néctar Watts Durazno»): solo marcas frecuentes y que no sean palabras comunes
    comunes = {'gourmet', 'ideal', 'supremo', 'vivo', 'natural', 'light', 'gold', 'costa', 'original', 'casero', 'chile', 'premium', 'organico', 'protein', 'granola', 'sur'}
    frecuentes = sorted(((norm(oficial[k]), k) for k, v in formas.items() if sum(v.values()) >= 8 and len(k) >= 5 and k not in comunes), key=lambda x: -len(x[0]))
    vistos, sal = set(), []
    for p in filas:
        k = clave(p['marca'])
        if not k:
            n = ' ' + norm(p['nombre']) + ' '
            k = next((kk for t, kk in frecuentes if ' ' + t + ' ' in n), None)
            if not k:
                fuera['sin marca'] += 1; continue
        gtin = p['ean'].zfill(14)
        if gtin in vistos:
            fuera['repetido'] += 1; continue
        vistos.add(gtin)
        rubro, cat = clasificar(p['nombre'], p['etiquetas'], p['archivo'])
        q = cantidad(p['cant']) or cantidad(p['nombre']) or (None, None, 1)
        sal.append(dict(ean=p['ean'], marca=oficial[k], nombre=p['nombre'], rubro=rubro, categoria=cat, contenido=q[0], unidad=q[1], unidades=q[2], fuente=p['fuente'], url=p['url']))
    sal.sort(key=lambda p: p['ean'])
    os.makedirs(os.path.dirname(salida) or '.', exist_ok=True)
    with open(salida, 'w', encoding='utf-8', newline='\n') as f:
        for p in sal:
            f.write(json.dumps(p, ensure_ascii=False, separators=(',', ':')) + '\n')
    rub = collections.Counter(p['rubro'] for p in sal)
    with open(os.path.join(os.path.dirname(salida), 'abierto.json'), 'w', encoding='utf-8') as f:
        json.dump(dict(corte=corte, total=len(sal), rubros=dict(rub.most_common())), f, ensure_ascii=False, indent=1)
    print(len(sal), 'productos'); print('fuera:', dict(fuera)); print(dict(rub.most_common()))
    print('con contenido:', sum(p['contenido'] is not None for p in sal))


if __name__ == '__main__':
    main(*sys.argv[1:4])
