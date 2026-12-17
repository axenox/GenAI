# CLI-MCP-Server

[English](../../../../Development/MCP/MCP_servers_via_CLI.md)

Ein CLI-MCP-Server ist ein PHP-Prozess, den ein MCP-Client (VS Code, PhpStorm, ...) mit
`vendor/bin/mcp <endpoint-selector>` startet. Er spricht mit dem Client über Standardeingabe und
-ausgabe (STDIO) mit dem offiziellen PHP-MCP-SDK (`mcp/sdk`) und stellt die Tools einer aktivierten
[`McpServer`](../../../../../AI/Agents/McpServer.php)-Version bereit. Die Designer-Sicht beschreibt
[MCP-Server anlegen](../../MCP/Creating_MCP_servers.md).

## Komponenten

| Komponente | Zweck | Lebensdauer |
| --- | --- | --- |
| `bin/mcp` | Einstiegspunkt: konfiguriert die PHP-Fehlerausgabe, ruft die Fassade auf und macht aus unbehandelten Fehlern einen Exit-Code. | Prozess |
| `AiMcpCliServerFacade` | Besitzt die Prozessgrenze: erstellt den Server, führt den STDIO-Transport aus, meldet Transportfehler. | Prozess |
| `McpFactory` | Lädt den Endpoint einmal und baut unveränderliche Tool-Definitionen und kombinierte Server-/Skill-Anweisungen für das SDK. | Nur Start |
| `McpWorkbenchScope` | Startet, authentifiziert und beendet eine kurzlebige Workbench. | Je Scope |
| SDK-`Server` und `StdioTransport` | Protokoll, JSON-RPC-Framing, Schema-Validierung. Gehört dem SDK. | Prozess |
| `McpLogger` | PSR-3-Adapter und gemeinsamer Melde-Helfer. Leitet SDK- und MCP-Fehler an den zentralen Logger. Hält keine Workbench. | Prozess |
| `McpConversationEvents` | Hört auf SDK-Events und speichert jeden `tools/call`, bevor er validiert wird. | Prozess, keine Workbench |
| `AiToolMcpHandler` | Führt einen Tool-Aufruf in einer eigenen Workbench aus. | Je Aufruf |
| Zentraler Logger | Das reguläre Protokoll der Workbench (tägliche CSV-Datei und Debug-Widgets), wie bei jeder anderen Anfrage. | Prozessweit, siehe unten |

## Lebensdauer des Prozesses

```mermaid
sequenceDiagram
    autonumber
    participant C as MCP-Client
    participant P as bin/mcp + Fassade
    participant F as McpFactory
    participant W as Workbench
    participant L as Zentraler Logger
    participant S as SDK-Server (STDIO)

    C->>P: startet php vendor/bin/mcp selector
    P->>P: lädt den Autoloader, leitet PHP-Fehler nach STDERR
    P->>F: createServer(selector)

    rect rgb(235, 245, 255)
    Note over F,W: Start-Scope - der einzige Scope außerhalb von Tool-Aufrufen
    F->>W: new Workbench und start()
    W->>L: Logger wird hier erzeugt, erste Nutzung im Prozess
    F->>W: authentifiziert den Betriebssystembenutzer
    F->>W: lädt die exakte Endpoint-Version, baut Tool-Definitionen und Server-/Skill-Anweisungen
    Note over F,W: Tool-Regeln werden jetzt ausgewertet, deaktivierte Tools erhalten einen Warntext
    F->>W: stop(), schließt alle Datenbankverbindungen
    end

    F-->>P: unveränderliche Server-Definition, keine Workbench bleibt erhalten
    P->>S: run(StdioTransport) mit McpLogger als SDK-Logger

    Note over S: Leerlauf - zwischen Anfragen lebt keine Workbench
    C->>S: initialize, tools/list, ping
    S-->>C: beantwortet aus den gespeicherten Definitionen

    C->>S: tools/call
    Note over S,W: Jeder Aufruf startet und beendet eigene Workbenches - siehe nächstes Diagramm

    C->>S: schließt STDIN
    S-->>P: Exit-Code 0

    alt Start- oder Transportfehler
        P->>L: McpLogger schreibt die Exception (eine nicht gestartete Workbench genügt, um den Logger zu erreichen)
        P-->>C: STDERR mit Meldung und Log ID, Exit-Code 1
    end
```

Der zentrale Logger ist **prozessweit**: Die erste im Prozess erzeugte Workbench baut ihn auf und alle
späteren Scopes verwenden ihn weiter. Auch `McpLogger` braucht keine gestartete Workbench - bei Fehlern,
bevor ein Scope existiert, erzeugt er eine nicht gestartete Workbench nur, um diesen Logger zu erreichen.
Schlägt selbst das fehl, schreibt er den ursprünglichen Fehler und den Protokollierungsfehler nach `STDERR`.

Beim Start hängt `McpServer::getInstructions()` nicht leere Anweisungen zugeordneter Skills an den
gerenderten Endpoint-Text an. Für Endpoint-Concepts wird `GenericSkill` wiederverwendet. Ein gemeinsamer
`AiPrompt` wird aus einer explizit leeren HTTP-Anfrage erzeugt, niemals aus HTTP-Globals. Dieser
Rendering-Kontext hat eine leere Nachrichtenliste und keine Konversation, Seite, kein Widget und
keine ausgewählten Eingabedaten. `AbstractConcept` und Concept-Factories akzeptieren
`AiTaskHandlerInterface`; MCP benötigt daher keinen künstlichen KI-Agenten.

Endpoint-, Skill- und verschachtelte Skill-Concepts verwenden denselben Kontext. Ihre Tool-Modelle
werden in die reguläre Toolbox aufgenommen; direkt konfigurierte Tools werden zuletzt angewendet.
Formel- und Konfigurationsresolver funktionieren wie bei Agenten. Ausgelöste Concept-Fehler und
unbekannte Anweisungsplatzhalter gelangen zur Factory, die Startfehler protokolliert.
Prototypspezifisches Fallback-Verhalten bleibt unverändert. Konstruktoren eigener Concepts müssen
den Task-Handler-Vertrag akzeptieren, statt einen KI-Agenten vorauszusetzen.
Nach dem Stoppen der Start-Workbench hält das SDK nur kombinierten Text und unveränderliche Tool-Definitionen.

## Ein Tool-Aufruf

```mermaid
sequenceDiagram
    autonumber
    participant C as MCP-Client
    participant S as SDK-Server
    participant E as McpConversationEvents
    participant H as AiToolMcpHandler
    participant W as Workbench
    participant L as Zentraler Logger

    C->>S: tools/call
    S->>E: RequestEvent (vor der Validierung)

    rect rgb(235, 245, 255)
    Note over E,W: Empfangs-Scope
    E->>W: new Workbench, start(), authentifizieren
    E->>W: Konversation zuordnen, Tool-Nachricht im Status "in Arbeit" speichern
    E->>W: stop(), Verbindungen schließen
    end

    alt Die Anfrage konnte nicht gespeichert werden
        E->>L: McpLogger schreibt den Fehler
        S-->>C: JSON-RPC-Fehler, Tool wird nicht ausgeführt
    else Anfrage gespeichert
        S->>S: validiert die Argumente gegen das angebotene Schema
        alt Schema oder Tool-Name ungültig
            S->>E: ErrorEvent
            E->>L: McpLogger schreibt den Fehler
            rect rgb(255, 245, 235)
            Note over E,W: Ablehnungs-Scope
            E->>W: new Workbench, start(), authentifizieren
            E->>W: schließt die gespeicherte Nachricht als abgelehnt ab
            E->>W: stop(), Verbindungen schließen
            end
            S-->>C: JSON-RPC-Fehler
        else gültig
            S->>H: execute(arguments)
            rect rgb(235, 255, 240)
            Note over H,W: Ausführungs-Scope
            H->>W: new Workbench, start(), authentifizieren
            H->>W: erstellt exakte Handler-Version und Tool neu, ruft das Tool auf
            H->>L: McpLogger schreibt zuerst die Fehler fehlgeschlagener Ergebnisse
            H->>W: speichert die Ergebnisse in der Konversation
            H->>W: stop(), Verbindungen schließen
            end
            S->>E: ResponseEvent (bereits abgeschlossen, nichts zu tun)
            S-->>C: Ergebnis, fehlgeschlagene Ergebnisse enden mit Log ID
        end
    end
```

### Workbench-Scopes im Überblick

| Scope | Gestartet durch | Aufgabe | Beendet |
| --- | --- | --- | --- |
| Start | `McpFactory::createServer()` | Lädt den Endpoint und baut die Tool-Definitionen. | Bevor die erste Anfrage gelesen wird |
| Empfang | `McpConversationEvents` bei `RequestEvent` | Speichert den Versuch, bevor das SDK ihn validiert. | Direkt nach dem Speichern |
| Ausführung | `AiToolMcpHandler::execute()` | Erstellt Handler und Tool neu und führt den Aufruf aus. | In einem `finally`-Block nach dem Aufruf |
| Ablehnung | `McpConversationEvents` bei `ErrorEvent` | Schließt den Eintrag eines vom SDK abgewiesenen Aufrufs ab. | Direkt nach dem Speichern |

Jeder Scope wird von `McpWorkbenchScope::start()` erzeugt und von `McpWorkbenchScope::stop()` beendet.
Zwischen Scopes wird sonst nichts geteilt: Workbench, Task-Handler, Tool-Instanzen, Authentifizierungszustand
und Konversationsobjekte werden jedes Mal neu erstellt. Nur skalare Korrelationsdaten liegen in der
`McpRequestBridge`. Beim Beenden eines Scopes wird die Workbench gestoppt und ihre Datenverbindungen
**sowie** die separate Model-Loader-Verbindung werden geschlossen - auch wenn das Beenden fehlschlägt.
Sonst würde eine offene Lesetransaktion zwischen Anfragen Datenbanksperren halten.

## Protokollierung und Fehler

Fehler werden dort ins zentrale Protokoll geschrieben, wo sie auftreten - unabhängig davon, ob die
Konversation gespeichert werden kann:

- **Start- und Prozessfehler** - Laden des Endpoints, Tool-Definitionen, Start und Authentifizierung der
  Workbench, Transportfehler. Der Prozess endet mit Exit-Code 1 und gibt Meldung und `Log ID` auf `STDERR` aus.
- **SDK-Fehler** - das SDK erhält `McpLogger` als Logger. Warnungen und Fehler - auch Exceptions, die das SDK
  selbst nur auf Debug-Stufe meldet - werden mindestens mit Stufe `ERROR` gespeichert, damit die
  Pufferung sie nicht verwirft. Routineverkehr und Anfrage-Payloads des SDK werden nicht kopiert.
- **Protokollfehler** - jedes SDK-`ErrorEvent`, auch für Anfragen, die keine Tool-Aufrufe sind. Die
  JSON-RPC-Antwort bleibt unverändert und enthält keinen Log-Verweis.
- **Fehlgeschlagene Tool-Ergebnisse** - werden protokolliert, bevor die Konversation gespeichert wird,
  einschließlich Fehlschlägen, die nur Warnungen enthalten (etwa ungültige Argumente), und korrigierbarer
  Ablehnungen ohne Exception. Der Ergebnistext endet für jede protokollierte Exception mit `Log ID: xxx`.
- **Speicher- und Beendigungsfehler** - werden separat gemeldet. Sie verwerfen nie ein fertiges Ergebnis und
  führen nie zu einer erneuten Ausführung eines Tools.

`McpLogger::logException()` schreibt jede Exception nur einmal, auch wenn sie mehrere Grenzen passiert,
verpackt fremde Exceptions in `InternalError`, damit das Debug-Widget verfügbar bleibt, und behält höhere
Schweregrade bei. Berechtigungsablehnungen werden für die Sicherheitsüberwachung protokolliert, dem Client
aber nicht im Detail gezeigt.

Die Protokollierung benötigt weder erfolgreiche Authentifizierung noch eine funktionierende
Modelldatenbank. Können PHP, der Autoloader, die Konfiguration oder der Logger selbst nicht initialisiert
werden, fallen die Diagnosen auf `STDERR` zurück.

**Bekannte Einschränkung:** Die privaten STDIO-Ablehnungen des SDK vor der Verarbeitung - fehlerhafte
Eingaben und einige Ablehnungen der Protokollversion oder Protokoll-Era - werden direkt zurückgegeben,
ohne Logger oder Fehlerereignis. Für den Client sind sie sichtbar, stehen aber nicht im zentralen
Protokoll. Ihre Erfassung erfordert eine SDK-Änderung; die installierte Abhängigkeit bleibt absichtlich
unverändert.

Wie Aufrufe in der Konversationsübersicht gespeichert werden, beschreibt das
[MCP-Konversationsprotokoll](MCP_conversation_logging.md).

## Tool-Adapter

Der Adapter konvertiert Metadaten und Ergebnisse von `AiToolInterface` an der MCP-Grenze - die
Tool-Prototypen bleiben MCP-unabhängig.

- Die angebotene Beschreibung kombiniert die Tool-Beschreibung mit ihren Nutzungsregeln. Bei
  deaktivierten Tools zeigt sie stattdessen den Deaktivierungsgrund, ohne die Regeln auszuwerten.
  Deaktivierte Tools bleiben gelistet, damit Clients erklären können, was zu konfigurieren ist.
- Das Eingabeschema wird aus den Service-Parametern des Tools erzeugt und erhält benutzerdefinierte
  Schemas, Standardwerte, Beispiele und Pflichtargumente.
- Fehlgeschlagene Ergebnisse enthalten `Log ID: xxx` für Exceptions der Stufe Error, passend zum
  Power-UI-Fehlermonitor. Die ID gehört zur Installation, in der der MCP-Prozess läuft.

## Regeln für Tools und eigenen Code

- **`STDOUT` sauber halten.** Jede nicht leere Zeile auf `STDOUT` muss eine MCP-JSON-RPC-Nachricht sein.
  Geben Sie in Tools, Concepts oder Events niemals Daten per `echo`, `print` oder Dump aus - der Client meldet
  sonst einen Protokoll-Parserfehler. PHP-Diagnosen werden nach `STDERR` geleitet.
- **Keinen Zustand zwischen Aufrufen halten.** Tools werden für jeden Aufruf in einer neuen Workbench neu
  erstellt. Halten Sie keine Workbench, kein Tool und keinen Anfragezustand in statischen Variablen oder im
  langlebigen Server.
- **Typisierte Exceptions werfen.** Plattform-Exceptions werden mit Debug-Widgets protokolliert und
  erscheinen als `Log ID`.
- **Nach Änderungen neu starten.** Der Prozess lädt Endpoint-Version, Tools und Skills einmal beim Start. Starten
  Sie ihn nach Änderungen an PHP-Code, Endpoint-Konfiguration, Tools, Skills oder Skill-Zuordnungen neu.

## Tests

Siehe [Automatische MCP-Tests](Automated_MCP_tests.md).
