#!/usr/bin/env python3
"""Write the 16 translations of every add-on's language files from en-GB.

    python tools/build-languages.py                       # every add-on
    python tools/build-languages.py plg_system_csmcpforjrst
    python tools/build-languages.py --translations i18n/  # folder of <element>.json

For each add-on and each of the 16 tags below, writes
language/<tag>/plg_system_<element>.ini and .sys.ini with every en-GB key, in
en-GB's order, under en-GB's header comment, and rewrites the manifest's
<languages> block to list all 17 tags (en-GB in its alphabetical place, the
same order as MCP for J core and Next Boards).

Where each value comes from, first match wins:
  1. the plugin name key (PLG_SYSTEM_<X>): kept in English, like core;
  2. the six shared install-message keys (suffixes in TEMPLATES): the wording
     below, the same for every add-on in both add-on repos;
  3. <translations>/<element>.json: {"de-DE": {"KEY": "text", ...}, ...};
  4. the value already in that language's file (so finished translations
     survive a re-run).
A key with none of these stops the run: Joomla shows a missing key as the raw
constant, it does not fall back to English per key.

Text in the JSON and in TEMPLATES is plain text: write " as ", the script
writes it to the .ini as \\". Every translation must keep en-GB's %s / %1$s /
%d tokens, its HTML tags, its &entities; and its {placeholders}, or the run stops.
It also stops when script.php asks for a key (MSG . 'X' or Text::_('PLG_…'))
that isn't in the en-GB .ini / .sys.ini. Pick keys with if/else, not a
ternary, so every key name appears in full for this check.

Then run: php tests/verify-manifest.php <add-on>   (17 of 17, PASS).
"""
import json, os, re, sys

TAGS = ['cs-CZ', 'de-DE', 'el-GR', 'es-ES', 'fr-FR', 'it-IT', 'ja-JP', 'nb-NO',
        'nl-NL', 'nn-NO', 'pl-PL', 'pt-BR', 'ru-RU', 'sv-SE', 'tr-TR', 'zh-CN']

# Shared install messages (script.php passes the add-on name, e.g. "MCP for
# Next Boards", the vendor product name and the URLs as arguments).
#   _POSTINSTALL_NO_CORE            %s  add-on name
#   _POSTINSTALL_AUTOENABLE_FAILED  %1$s add-on name, %2$s error text
#   _POSTINSTALL_OK                 %s  add-on name
#   _POSTINSTALL_VENDOR_MISSING     %s  vendor product
#   _POSTINSTALL_VENDOR_FOUND       %1$s vendor product, %2$s first tool to run
#   _POSTINSTALL_NEXT               %1$s MCP for J URL, %2$s its Support screen URL
TEMPLATES = {
    'en-GB': {
        'NO_CORE': '%s was installed but left switched off, because MCP for J is not on this site. This add-on only adds tools to MCP for J and does nothing on its own. Install MCP for J first, then enable this plugin under System → Plugins. Nothing is broken and the site is unaffected.',
        'AUTOENABLE_FAILED': '%1$s could not switch itself on (%2$s). Enable it under System → Plugins.',
        'OK': '%s is installed and enabled. Its tools are now available to the AI clients connected through MCP for J. This add-on has no admin screen of its own: the tools appear in your AI client by themselves.',
        'VENDOR_MISSING': '%s is not installed on this site yet, so the tools in this add-on will report "not installed" until it is.',
        'VENDOR_FOUND': '%1$s found. Ask your AI client to run %2$s first: it checks that everything is ready.',
        'NEXT': 'Next: <a href="%1$s">open MCP for J</a> to see the new tools. Need help? Use MCP for J\'s <a href="%2$s">Support screen</a>.',
    },
    'cs-CZ': {
        'NO_CORE': 'Doplněk %s byl nainstalován, ale zůstal vypnutý, protože na tomto webu není MCP for J. Tento doplněk pouze přidává nástroje do MCP for J a sám o sobě nic nedělá. Nejprve nainstalujte MCP for J a potom tento plugin povolte v Systém → Pluginy. Nic není poškozené a web tím není ovlivněn.',
        'AUTOENABLE_FAILED': 'Doplněk %1$s se nepodařilo automaticky zapnout (%2$s). Povolte jej v Systém → Pluginy.',
        'OK': 'Doplněk %s je nainstalován a zapnut. Jeho nástroje jsou nyní k dispozici AI klientům připojeným přes MCP for J. Tento doplněk nemá vlastní administrační obrazovku: nástroje se ve vašem AI klientovi objeví samy.',
        'VENDOR_MISSING': 'Rozšíření %s na tomto webu zatím není nainstalováno, takže nástroje tohoto doplňku budou hlásit „není nainstalováno“, dokud ho nenainstalujete.',
        'VENDOR_FOUND': 'Rozšíření %1$s bylo nalezeno. Požádejte svého AI klienta, aby jako první spustil %2$s: ověří, že je vše připraveno.',
        'NEXT': 'Další krok: <a href="%1$s">otevřete MCP for J</a> a podívejte se na nové nástroje. Potřebujete pomoc? Použijte <a href="%2$s">obrazovku Podpora</a> v MCP for J.',
    },
    'de-DE': {
        'NO_CORE': 'Das Add-on %s wurde installiert, bleibt aber ausgeschaltet, weil MCP for J auf dieser Website nicht vorhanden ist. Dieses Add-on fügt MCP for J nur Werkzeuge hinzu und tut allein nichts. Installieren Sie zuerst MCP for J und aktivieren Sie dieses Plugin dann unter System → Plugins. Nichts ist kaputt, und die Website ist nicht betroffen.',
        'AUTOENABLE_FAILED': 'Das Add-on %1$s konnte sich nicht selbst einschalten (%2$s). Aktivieren Sie es unter System → Plugins.',
        'OK': 'Das Add-on %s ist installiert und aktiviert. Seine Werkzeuge stehen jetzt den KI-Clients zur Verfügung, die über MCP for J verbunden sind. Dieses Add-on hat keine eigene Verwaltungsseite: Die Werkzeuge erscheinen von selbst in Ihrem KI-Client.',
        'VENDOR_MISSING': '%s ist auf dieser Website noch nicht installiert. Bis dahin melden die Werkzeuge dieses Add-ons „nicht installiert“.',
        'VENDOR_FOUND': '%1$s gefunden. Lassen Sie Ihren KI-Client zuerst %2$s ausführen: Es prüft, ob alles bereit ist.',
        'NEXT': 'Nächster Schritt: <a href="%1$s">MCP for J öffnen</a>, um die neuen Werkzeuge zu sehen. Brauchen Sie Hilfe? Nutzen Sie die <a href="%2$s">Support-Seite</a> von MCP for J.',
    },
    'el-GR': {
        'NO_CORE': 'Το πρόσθετο %s εγκαταστάθηκε αλλά παρέμεινε απενεργοποιημένο, επειδή το MCP for J δεν υπάρχει σε αυτόν τον ιστότοπο. Αυτό το πρόσθετο απλώς προσθέτει εργαλεία στο MCP for J και από μόνο του δεν κάνει τίποτα. Εγκαταστήστε πρώτα το MCP for J και στη συνέχεια ενεργοποιήστε αυτό το plugin από Σύστημα → Πρόσθετα. Τίποτα δεν έχει χαλάσει και ο ιστότοπος δεν επηρεάζεται.',
        'AUTOENABLE_FAILED': 'Το πρόσθετο %1$s δεν μπόρεσε να ενεργοποιηθεί αυτόματα (%2$s). Ενεργοποιήστε το από Σύστημα → Πρόσθετα.',
        'OK': 'Το πρόσθετο %s εγκαταστάθηκε και ενεργοποιήθηκε. Τα εργαλεία του είναι πλέον διαθέσιμα στους πελάτες AI που συνδέονται μέσω του MCP for J. Αυτό το πρόσθετο δεν έχει δική του σελίδα διαχείρισης: τα εργαλεία εμφανίζονται μόνα τους στον πελάτη AI σας.',
        'VENDOR_MISSING': 'Το %s δεν έχει εγκατασταθεί ακόμη σε αυτόν τον ιστότοπο, οπότε τα εργαλεία αυτού του πρόσθετου θα αναφέρουν «δεν είναι εγκατεστημένο» μέχρι να εγκατασταθεί.',
        'VENDOR_FOUND': 'Βρέθηκε το %1$s. Ζητήστε από τον πελάτη AI σας να εκτελέσει πρώτα το %2$s: ελέγχει ότι όλα είναι έτοιμα.',
        'NEXT': 'Επόμενο βήμα: <a href="%1$s">ανοίξτε το MCP for J</a> για να δείτε τα νέα εργαλεία. Χρειάζεστε βοήθεια; Χρησιμοποιήστε τη <a href="%2$s">σελίδα Υποστήριξης</a> του MCP for J.',
    },
    'es-ES': {
        'NO_CORE': 'El complemento %s se ha instalado, pero se ha dejado desactivado porque MCP for J no está en este sitio. Este complemento solo añade herramientas a MCP for J y por sí solo no hace nada. Instale primero MCP for J y después active este plugin en Sistema → Plugins. No se ha roto nada y el sitio no se ve afectado.',
        'AUTOENABLE_FAILED': 'El complemento %1$s no ha podido activarse solo (%2$s). Actívelo en Sistema → Plugins.',
        'OK': 'El complemento %s está instalado y activado. Sus herramientas ya están disponibles para los clientes de IA conectados mediante MCP for J. Este complemento no tiene pantalla de administración propia: las herramientas aparecen solas en su cliente de IA.',
        'VENDOR_MISSING': '%s aún no está instalado en este sitio, así que las herramientas de este complemento indicarán «no instalado» hasta que lo esté.',
        'VENDOR_FOUND': 'Se ha encontrado %1$s. Pida a su cliente de IA que ejecute primero %2$s: comprueba que todo está listo.',
        'NEXT': 'Siguiente paso: <a href="%1$s">abra MCP for J</a> para ver las nuevas herramientas. ¿Necesita ayuda? Use la <a href="%2$s">pantalla de Soporte</a> de MCP for J.',
    },
    'fr-FR': {
        'NO_CORE': "Le module complémentaire %s a été installé mais laissé désactivé, car MCP for J n'est pas présent sur ce site. Ce module ajoute seulement des outils à MCP for J et ne fait rien tout seul. Installez d'abord MCP for J, puis activez ce plugin dans Système → Plugins. Rien n'est cassé et le site n'est pas affecté.",
        'AUTOENABLE_FAILED': "Le module complémentaire %1$s n'a pas pu s'activer tout seul (%2$s). Activez-le dans Système → Plugins.",
        'OK': "Le module complémentaire %s est installé et activé. Ses outils sont maintenant disponibles pour les clients IA connectés via MCP for J. Ce module n'a pas d'écran d'administration propre : les outils apparaissent d'eux-mêmes dans votre client IA.",
        'VENDOR_MISSING': "%s n'est pas encore installé sur ce site : d'ici là, les outils de ce module indiqueront « non installé ».",
        'VENDOR_FOUND': "%1$s détecté. Demandez à votre client IA d'exécuter d'abord %2$s : il vérifie que tout est prêt.",
        'NEXT': 'Étape suivante : <a href="%1$s">ouvrez MCP for J</a> pour voir les nouveaux outils. Besoin d\'aide ? Utilisez l\'<a href="%2$s">écran Support</a> de MCP for J.',
    },
    'it-IT': {
        'NO_CORE': 'Il componente aggiuntivo %s è stato installato ma lasciato disattivato, perché MCP for J non è presente su questo sito. Questo componente aggiuntivo aggiunge solo strumenti a MCP for J e da solo non fa nulla. Installa prima MCP for J, poi attiva questo plugin in Sistema → Plugin. Non si è rotto nulla e il sito non ne risente.',
        'AUTOENABLE_FAILED': 'Il componente aggiuntivo %1$s non è riuscito ad attivarsi da solo (%2$s). Attivalo in Sistema → Plugin.',
        'OK': 'Il componente aggiuntivo %s è installato e attivo. I suoi strumenti sono ora disponibili per i client IA collegati tramite MCP for J. Questo componente aggiuntivo non ha una propria schermata di amministrazione: gli strumenti compaiono da soli nel tuo client IA.',
        'VENDOR_MISSING': '%s non è ancora installato su questo sito, quindi gli strumenti di questo componente aggiuntivo segnaleranno «non installato» finché non lo sarà.',
        'VENDOR_FOUND': '%1$s rilevato. Chiedi al tuo client IA di eseguire per primo %2$s: verifica che sia tutto pronto.',
        'NEXT': 'Passo successivo: <a href="%1$s">apri MCP for J</a> per vedere i nuovi strumenti. Serve aiuto? Usa la <a href="%2$s">schermata Supporto</a> di MCP for J.',
    },
    'ja-JP': {
        'NO_CORE': 'アドオン %s はインストールされましたが、このサイトに MCP for J がないため無効のままです。このアドオンは MCP for J にツールを追加するだけで、単独では何もしません。先に MCP for J をインストールしてから、システム → プラグイン でこのプラグインを有効にしてください。何も壊れておらず、サイトへの影響はありません。',
        'AUTOENABLE_FAILED': 'アドオン %1$s を自動で有効にできませんでした（%2$s）。システム → プラグイン で有効にしてください。',
        'OK': 'アドオン %s がインストールされ、有効になりました。MCP for J で接続している AI クライアントから、そのツールを使えるようになりました。このアドオンには専用の管理画面はありません。ツールは AI クライアントに自動的に表示されます。',
        'VENDOR_MISSING': '%s はまだこのサイトにインストールされていません。インストールされるまで、このアドオンのツールは「未インストール」と報告します。',
        'VENDOR_FOUND': '%1$s が見つかりました。まず AI クライアントに %2$s を実行させてください。準備がすべて整っているかを確認します。',
        'NEXT': '次のステップ：<a href="%1$s">MCP for J を開いて</a>新しいツールを確認してください。お困りの場合は、MCP for J の<a href="%2$s">サポート画面</a>をご利用ください。',
    },
    'nb-NO': {
        'NO_CORE': 'Tillegget %s ble installert, men står avslått fordi MCP for J ikke finnes på dette nettstedet. Dette tillegget legger bare til verktøy i MCP for J og gjør ingenting alene. Installer MCP for J først, og aktiver deretter denne utvidelsen under System → Programtillegg. Ingenting er ødelagt, og nettstedet er ikke berørt.',
        'AUTOENABLE_FAILED': 'Tillegget %1$s klarte ikke å slå seg på selv (%2$s). Aktiver det under System → Programtillegg.',
        'OK': 'Tillegget %s er installert og aktivert. Verktøyene er nå tilgjengelige for AI-klientene som er koblet til via MCP for J. Tillegget har ingen egen administrasjonsside: verktøyene dukker opp i AI-klienten av seg selv.',
        'VENDOR_MISSING': '%s er ikke installert på dette nettstedet ennå, så verktøyene i dette tillegget vil melde «ikke installert» til det er det.',
        'VENDOR_FOUND': '%1$s funnet. Be AI-klienten din kjøre %2$s først: verktøyet sjekker at alt er klart.',
        'NEXT': 'Neste steg: <a href="%1$s">åpne MCP for J</a> for å se de nye verktøyene. Trenger du hjelp? Bruk <a href="%2$s">Støtte-siden</a> i MCP for J.',
    },
    'nl-NL': {
        'NO_CORE': 'De add-on %s is geïnstalleerd maar uitgeschakeld gelaten, omdat MCP for J niet op deze site staat. Deze add-on voegt alleen tools toe aan MCP for J en doet op zichzelf niets. Installeer eerst MCP for J en schakel deze plugin daarna in via Systeem → Plugins. Er is niets kapot en de site ondervindt geen gevolgen.',
        'AUTOENABLE_FAILED': 'De add-on %1$s kon zichzelf niet inschakelen (%2$s). Schakel hem in via Systeem → Plugins.',
        'OK': 'De add-on %s is geïnstalleerd en ingeschakeld. De tools zijn nu beschikbaar voor de AI-clients die via MCP for J verbonden zijn. Deze add-on heeft geen eigen beheerscherm: de tools verschijnen vanzelf in uw AI-client.',
        'VENDOR_MISSING': '%s is nog niet op deze site geïnstalleerd, dus de tools van deze add-on melden „niet geïnstalleerd” totdat het dat wel is.',
        'VENDOR_FOUND': '%1$s gevonden. Laat uw AI-client eerst %2$s uitvoeren: die controleert of alles klaar is.',
        'NEXT': 'Volgende stap: <a href="%1$s">open MCP for J</a> om de nieuwe tools te zien. Hulp nodig? Gebruik het <a href="%2$s">Support-scherm</a> van MCP for J.',
    },
    'nn-NO': {
        'NO_CORE': 'Tillegget %s vart installert, men står avslått fordi MCP for J ikkje finst på denne nettstaden. Dette tillegget legg berre til verktøy i MCP for J og gjer ingenting åleine. Installer MCP for J først, og aktiver deretter denne utvidinga under System → Programtillegg. Ingenting er øydelagt, og nettstaden er ikkje råka.',
        'AUTOENABLE_FAILED': 'Tillegget %1$s klarte ikkje å slå seg på sjølv (%2$s). Aktiver det under System → Programtillegg.',
        'OK': 'Tillegget %s er installert og aktivert. Verktøya er no tilgjengelege for AI-klientane som er kopla til via MCP for J. Tillegget har inga eiga administrasjonsside: verktøya dukkar opp i AI-klienten av seg sjølv.',
        'VENDOR_MISSING': '%s er ikkje installert på denne nettstaden enno, så verktøya i dette tillegget vil melde «ikkje installert» til det er det.',
        'VENDOR_FOUND': '%1$s funne. Be AI-klienten din køyre %2$s først: verktøyet sjekkar at alt er klart.',
        'NEXT': 'Neste steg: <a href="%1$s">opne MCP for J</a> for å sjå dei nye verktøya. Treng du hjelp? Bruk <a href="%2$s">Støtte-sida</a> i MCP for J.',
    },
    'pl-PL': {
        'NO_CORE': 'Dodatek %s został zainstalowany, ale pozostał wyłączony, ponieważ na tej witrynie nie ma MCP for J. Ten dodatek tylko dodaje narzędzia do MCP for J i sam niczego nie robi. Najpierw zainstaluj MCP for J, a potem włącz ten plugin w System → Wtyczki. Nic nie jest uszkodzone, a witryna działa bez zmian.',
        'AUTOENABLE_FAILED': 'Dodatek %1$s nie mógł włączyć się automatycznie (%2$s). Włącz go w System → Wtyczki.',
        'OK': 'Dodatek %s jest zainstalowany i włączony. Jego narzędzia są teraz dostępne dla klientów AI połączonych przez MCP for J. Ten dodatek nie ma własnego ekranu administracyjnego: narzędzia pojawiają się w kliencie AI same.',
        'VENDOR_MISSING': 'Rozszerzenie %s nie jest jeszcze zainstalowane na tej witrynie, więc do tego czasu narzędzia tego dodatku będą zgłaszać „nie zainstalowano”.',
        'VENDOR_FOUND': 'Wykryto %1$s. Poproś swojego klienta AI, aby najpierw uruchomił %2$s: to narzędzie sprawdza, czy wszystko jest gotowe.',
        'NEXT': 'Następny krok: <a href="%1$s">otwórz MCP for J</a>, aby zobaczyć nowe narzędzia. Potrzebujesz pomocy? Skorzystaj z <a href="%2$s">ekranu Wsparcie</a> w MCP for J.',
    },
    'pt-BR': {
        'NO_CORE': 'O complemento %s foi instalado, mas ficou desativado porque o MCP for J não está neste site. Este complemento apenas adiciona ferramentas ao MCP for J e sozinho não faz nada. Instale primeiro o MCP for J e depois ative este plugin em Sistema → Plugins. Nada foi quebrado e o site não foi afetado.',
        'AUTOENABLE_FAILED': 'O complemento %1$s não conseguiu se ativar sozinho (%2$s). Ative-o em Sistema → Plugins.',
        'OK': 'O complemento %s está instalado e ativado. As ferramentas dele já estão disponíveis para os clientes de IA conectados pelo MCP for J. Este complemento não tem tela de administração própria: as ferramentas aparecem sozinhas no seu cliente de IA.',
        'VENDOR_MISSING': '%s ainda não está instalado neste site, então as ferramentas deste complemento vão informar “não instalado” até que esteja.',
        'VENDOR_FOUND': '%1$s encontrado. Peça ao seu cliente de IA para executar primeiro %2$s: ele verifica se está tudo pronto.',
        'NEXT': 'Próximo passo: <a href="%1$s">abra o MCP for J</a> para ver as novas ferramentas. Precisa de ajuda? Use a <a href="%2$s">tela de Suporte</a> do MCP for J.',
    },
    'ru-RU': {
        'NO_CORE': 'Дополнение %s установлено, но оставлено выключенным, потому что на этом сайте нет MCP for J. Это дополнение только добавляет инструменты в MCP for J и само по себе ничего не делает. Сначала установите MCP for J, затем включите этот плагин в разделе Система → Плагины. Ничего не сломано, сайт работает как прежде.',
        'AUTOENABLE_FAILED': 'Дополнение %1$s не удалось включить автоматически (%2$s). Включите его в разделе Система → Плагины.',
        'OK': 'Дополнение %s установлено и включено. Его инструменты теперь доступны ИИ-клиентам, подключённым через MCP for J. У этого дополнения нет собственной страницы администрирования: инструменты сами появляются в вашем ИИ-клиенте.',
        'VENDOR_MISSING': 'Расширение %s пока не установлено на этом сайте, поэтому до его установки инструменты этого дополнения будут сообщать «не установлено».',
        'VENDOR_FOUND': 'Обнаружено расширение %1$s. Попросите ИИ-клиент сначала запустить %2$s: этот инструмент проверит, что всё готово.',
        'NEXT': 'Следующий шаг: <a href="%1$s">откройте MCP for J</a>, чтобы увидеть новые инструменты. Нужна помощь? Воспользуйтесь <a href="%2$s">страницей поддержки</a> MCP for J.',
    },
    'sv-SE': {
        'NO_CORE': 'Tillägget %s installerades men lämnades avstängt, eftersom MCP for J inte finns på den här webbplatsen. Tillägget lägger bara till verktyg i MCP for J och gör ingenting på egen hand. Installera MCP for J först och aktivera sedan det här pluginet under System → Plugins. Inget är trasigt och webbplatsen påverkas inte.',
        'AUTOENABLE_FAILED': 'Tillägget %1$s kunde inte slå på sig självt (%2$s). Aktivera det under System → Plugins.',
        'OK': 'Tillägget %s är installerat och aktiverat. Dess verktyg är nu tillgängliga för AI-klienterna som är anslutna via MCP for J. Tillägget har ingen egen administrationssida: verktygen dyker upp i din AI-klient av sig själva.',
        'VENDOR_MISSING': '%s är inte installerat på den här webbplatsen ännu, så verktygen i det här tillägget rapporterar ”inte installerat” tills det är det.',
        'VENDOR_FOUND': '%1$s hittades. Be din AI-klient att köra %2$s först: verktyget kontrollerar att allt är klart.',
        'NEXT': 'Nästa steg: <a href="%1$s">öppna MCP for J</a> för att se de nya verktygen. Behöver du hjälp? Använd <a href="%2$s">supportsidan</a> i MCP for J.',
    },
    'tr-TR': {
        'NO_CORE': "%s eklentisi kuruldu ancak bu sitede MCP for J olmadığı için kapalı bırakıldı. Bu eklenti yalnızca MCP for J'ye araç ekler ve tek başına hiçbir şey yapmaz. Önce MCP for J'yi kurun, ardından bu eklentiyi Sistem → Eklentiler bölümünden etkinleştirin. Hiçbir şey bozulmadı ve site etkilenmedi.",
        'AUTOENABLE_FAILED': '%1$s eklentisi kendini otomatik olarak açamadı (%2$s). Sistem → Eklentiler bölümünden etkinleştirin.',
        'OK': '%s eklentisi kuruldu ve etkinleştirildi. Araçları artık MCP for J üzerinden bağlanan yapay zekâ istemcilerinin kullanımında. Bu eklentinin kendi yönetim ekranı yoktur: araçlar yapay zekâ istemcinizde kendiliğinden görünür.',
        'VENDOR_MISSING': '%s henüz bu sitede kurulu değil; kurulana kadar bu eklentinin araçları “kurulu değil” bildirecek.',
        'VENDOR_FOUND': '%1$s bulundu. Yapay zekâ istemcinizden önce %2$s aracını çalıştırmasını isteyin: her şeyin hazır olduğunu denetler.',
        'NEXT': "Sonraki adım: yeni araçları görmek için <a href=\"%1$s\">MCP for J'yi açın</a>. Yardım mı gerekiyor? MCP for J'nin <a href=\"%2$s\">Destek ekranını</a> kullanın.",
    },
    'zh-CN': {
        'NO_CORE': '附加组件 %s 已安装，但仍保持停用状态，因为本站没有安装 MCP for J。此附加组件只是为 MCP for J 添加工具，单独使用不会有任何作用。请先安装 MCP for J，然后在 系统 → 插件 中启用此插件。没有任何东西损坏，网站不受影响。',
        'AUTOENABLE_FAILED': '附加组件 %1$s 无法自动启用（%2$s）。请在 系统 → 插件 中启用它。',
        'OK': '附加组件 %s 已安装并启用。通过 MCP for J 连接的 AI 客户端现在可以使用它的工具。此附加组件没有自己的管理页面：这些工具会自动出现在您的 AI 客户端中。',
        'VENDOR_MISSING': '本站尚未安装 %s，在安装之前，此附加组件的工具会报告“未安装”。',
        'VENDOR_FOUND': '已检测到 %1$s。请先让您的 AI 客户端运行 %2$s：它会检查一切是否就绪。',
        'NEXT': '下一步：<a href="%1$s">打开 MCP for J</a> 查看新工具。需要帮助？请使用 MCP for J 的<a href="%2$s">支持页面</a>。',
    },
}

KEY_RE = re.compile(r'^([A-Z0-9_]+)="(.*)"\s*$')
TOKEN_RE = re.compile(r'%(?:\d+\$)?[sd]')
TAG_RE = re.compile(r'</?[a-zA-Z][^>]*>')
ENTITY_RE = re.compile(r'&#?[a-zA-Z0-9]+;')
BRACE_RE = re.compile(r'\{[A-Za-z0-9_]+\}')
USED_RE = re.compile(r"MSG \. '([A-Z0-9_]+)'|Text::(?:_|sprintf)\(\s*'(PLG_SYSTEM_[A-Z0-9_]+)'")


def unescape(v):
    return v.replace('\\"', '"')


def escape(v):
    return v.replace('\\"', '"').replace('"', '\\"')


def read_ini(path):
    """[(kind, text)] where kind is 'line' (comment/blank) or a key; values unescaped."""
    out = []
    with open(path, encoding='utf-8') as f:
        for raw in f.read().splitlines():
            m = KEY_RE.match(raw)
            out.append((m.group(1), unescape(m.group(2))) if m else ('', raw))
    return out


def shape(v):
    return (sorted(TOKEN_RE.findall(v)), [re.sub(r'\s+', ' ', t) for t in TAG_RE.findall(v)],
            sorted(ENTITY_RE.findall(TAG_RE.sub('', v))), sorted(BRACE_RE.findall(v)))


def template_for(key, element_upper):
    prefix = f'PLG_SYSTEM_{element_upper}_POSTINSTALL_'
    if key.startswith(prefix) and key[len(prefix):] in TEMPLATES['en-GB']:
        return key[len(prefix):]
    return None


def build(addon, translations_dir, errors):
    element = addon.replace('plg_system_', '')
    upper = element.upper()
    manifest = os.path.join(addon, element + '.xml')
    xml = open(manifest, encoding='utf-8', newline='').read()
    m = re.search(r'([ \t]*)<languages(\s+folder="([^"]*)")?\s*>.*?</languages>', xml, re.S)
    if not m:
        errors.append(f'{addon}: no <languages> block')
        return
    indent, folder = m.group(1), m.group(3) or ''
    langroot = os.path.join(addon, folder) if folder else addon
    if not folder:
        langroot = os.path.join(addon, 'language')
    en_dir = os.path.join(langroot, 'en-GB')
    files = [f'plg_system_{element}.ini', f'plg_system_{element}.sys.ini']

    extra = {}
    jpath = os.path.join(translations_dir, element + '.json') if translations_dir else ''
    if jpath and os.path.isfile(jpath):
        extra = json.load(open(jpath, encoding='utf-8'))

    en_keys, en_vals = set(), {}
    for fname in files:
        for k, v in read_ini(os.path.join(en_dir, fname)):
            if not k:
                continue
            if k in en_vals and en_vals[k] != v:
                errors.append(f'{addon}: {k} has different en-GB text in the .ini and the .sys.ini (one translation serves both; make them the same)')
            en_keys.add(k)
            en_vals[k] = v
    script = os.path.join(addon, 'script.php')
    if os.path.isfile(script):
        for a, b in USED_RE.findall(open(script, encoding='utf-8').read()):
            key = f'PLG_SYSTEM_{upper}_POSTINSTALL_{a}' if a else b
            if key not in en_keys:
                errors.append(f'{addon}/script.php uses {key}, which is not in the en-GB language files')

    for fname in files:
        en = read_ini(os.path.join(en_dir, fname))
        for k, v in en:
            if k and template_for(k, upper):
                want = TEMPLATES['en-GB'][template_for(k, upper)]
                if v != want:
                    errors.append(f'{addon}/{fname}: {k} must use the shared wording:\n    {want}')
        for tag in TAGS:
            path = os.path.join(langroot, tag, fname)
            existing = dict(x for x in read_ini(path) if x[0]) if os.path.isfile(path) else {}
            lines = []
            for k, v in en:
                if not k:
                    lines.append(v)
                    continue
                t = template_for(k, upper)
                if k == f'PLG_SYSTEM_{upper}':
                    val = v
                elif t:
                    val = TEMPLATES[tag][t]
                elif k in extra.get(tag, {}):
                    val = extra[tag][k]
                elif k in existing:
                    val = existing[k]
                else:
                    errors.append(f'{addon}/{tag}/{fname}: no translation for {k}')
                    continue
                if shape(val) != shape(v):
                    errors.append(f'{addon}/{tag}/{fname}: {k} changes the %-tokens, HTML tags, entities or {{placeholders}} of en-GB')
                lines.append(f'{k}="{escape(val)}"')
            os.makedirs(os.path.dirname(path), exist_ok=True)
            with open(path, 'w', encoding='utf-8', newline='\n') as f:
                f.write('\n'.join(lines) + '\n')

    nl = '\r\n' if '\r\n' in xml else '\n'
    prefix = '' if folder else 'language/'
    rows = [f'{indent}<languages{m.group(2) or ""}>']
    for tag in sorted(TAGS + ['en-GB']):
        for fname in files:
            rows.append(f'{indent}\t<language tag="{tag}">{prefix}{tag}/{fname}</language>')
    rows.append(f'{indent}</languages>')
    xml = xml[:m.start()] + nl.join(rows) + xml[m.end():]
    with open(manifest, 'w', encoding='utf-8', newline='') as f:
        f.write(xml)


def main(argv):
    translations = ''
    if '--translations' in argv:
        i = argv.index('--translations')
        translations = argv[i + 1]
        argv = argv[:i] + argv[i + 2:]
    root = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
    os.chdir(root)
    addons = [a.rstrip('/\\') for a in argv] or sorted(
        d for d in os.listdir('.') if d.startswith('plg_system_csmcpforj') and os.path.isdir(d))
    errors = []
    for addon in addons:
        build(addon, translations, errors)
    for e in errors:
        print('FAIL', e)
    print(f'{len(addons)} add-on(s), {len(errors)} problem(s)')
    return 1 if errors else 0


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))
