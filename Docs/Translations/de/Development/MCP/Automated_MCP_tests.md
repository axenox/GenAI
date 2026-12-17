# Automatische MCP-Tests

[English](../../../../Development/MCP/Automated_MCP_tests.md)

Wie Sie mit MCP Inspector prüfen, was ein Endpoint anbietet, steht unter
[MCP-Server testen](../../MCP/Testing_MCP_Servers.md).

## Automatische Prüfung

Führen Sie im **GenAI-Paketverzeichnis** `composer test:unit` für die Workbench-unabhängigen
Tests aus. [Tests](../../Testing/index.md) beschreibt die Ausführung innerhalb von ExFace.
Wenden Sie für den Beispiel-Endpoint zuerst die Konversationsschema- und Modellmigrationen an.
Führen Sie dann aus:

```powershell
.\Tests\Integration\Mcp\assert-endpoint-smoke.ps1 -EndpointSelector axenox.GenAI.ide_mcp_server
```

Der Smoke-Test benötigt sowohl `SearchModel` als auch `SearchComponents`. Er prüft die
angebotenen Schemas, Argumentnormalisierung der Modellsuche, schreibgeschützte Aufrufe mit
Text und Zahlen, die Ablehnung ungültiger Modellsuchargumente, die Verarbeitung nach Fehlern
und sauberes `STDOUT`. Die Komponentenregistrierung wird mit Suchbegriff und ohne Suchbegriff
abgefragt. Das Beispiel-Modellsuchtool hat keine Enum-Werte oder Standardargumente; dafür ist
ein Tool mit entsprechenden Metadaten erforderlich. Sie können die JSON-RPC-Testdaten auch
direkt übergeben:

```powershell
Get-Content .\Tests\Integration\Mcp\endpoint-smoke.jsonl | php .\bin\mcp axenox.GenAI.ide_mcp_server
```

Ohne Client wartet der gestartete Prozess auf Anfragen über `STDIN`. Das Schließen von
`STDIN` beendet den Prozess.

`McpConceptInstructionsTest` prüft das Rendern von Endpoint- und verschachtelten Skill-Concepts,
den leeren Start-Prompt, von Concepts beigesteuerte Tools, Toolbox-Zusammenführung und Fehler bei
fehlendem Kontext. `McpSkillInstructionsTest` prüft die Anweisungsreihenfolge, leere Anweisungen,
verschachtelte Platzierung und nicht verfügbare Platzhalter. Diese Tests verwenden eine nicht
gestartete echte Workbench ohne Datenbankzugriff.

## Protokollierung prüfen

`McpLoggerTest` und `McpToolResultLoggingTest` prüfen die Grenzen der zentralen Protokollierung: einmal
verpackte fremde Fehler, verschachtelte Grenzen, die einen Fehler nur einmal protokollieren, SDK-Warnungen
und Exceptions auf Debug-Stufe, Protokollfehler von Anfragen ohne Tool-Aufruf sowie fehlgeschlagene
Ergebnisse mit Warnungen oder ganz ohne Exception. Sie ersetzen den Logger der Workbench und benötigen keine
Datenbank.

Die Prozessgrenze prüfen Sie manuell, indem Sie einen nicht vorhandenen Endpoint starten
(`php .\bin\mcp axenox.GenAI.no_such_endpoint`): Der Prozess muss mit Exit-Code 1 enden und auf `STDERR`
eine `Log ID` ausgeben, die im Fehlermonitor erscheint, während `STDOUT` leer bleibt.

## Konversationsprotokoll prüfen

`McpConversationContractTest` prüft Gruppierungsgrenzen, die Trennung expliziter Chats,
Anfrage-/Fiber-Isolation, gesperrte Ausführung bei fehlender initialer Speicherung, Ablehnungen
durch das SDK vor der Ausführung und Konvertierung dauerhafter Diagnosen. Diese Workbench-
unabhängigen Tests beweisen weder konkurrierende Datenbankvergabe noch Autorisierung. Ohne
die erforderlichen Migrationen bleiben Tool-Aufrufe beim Live-Smoke-Test absichtlich gesperrt,
statt ohne Protokoll ausgeführt zu werden.

Prüfen Sie in der konfigurierten Installation auch initiale und abgeschlossene Nachrichten,
abgewiesene Versuche, gemeinsame Gruppierung und überlappende Anfragen. Der Smoke-Test sendet
absichtlich ungültige Anfragen; Warnungen im [Konversationsprotokoll](MCP_conversation_logging.md)
sind deshalb zu erwarten.
