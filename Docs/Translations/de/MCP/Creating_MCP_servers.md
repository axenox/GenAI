# MCP-Server anlegen

[English](../../../MCP/Creating_MCP_servers.md)

Ein MCP-Server wird wie ein KI-Agent konfiguriert, spricht aber nicht mit einem LLM. Er stellt einem
KI-Assistenten in einer IDE eine Reihe von [Tools](../AI/Tools/index.md) bereit. Das LLM des
Assistenten entscheidet, wann es sie aufruft. Das große Ganze zeigt die [Übersicht](index.md).

## Endpoint anlegen

1. Öffnen Sie unter **Administration → AI** die Seite **MCP Servers** und erstellen Sie einen Server.
2. Fügen Sie eine Version hinzu und aktivieren Sie sie. Verwenden Sie den Prototyp
   `axenox/genai/AI/Agents/McpServer.php` und lassen Sie die Modellverbindung leer.
3. Konfigurieren Sie die Tools der Version (siehe unten).
4. Notieren Sie den vollständigen Alias des Servers, etwa `axenox.GenAI.ide_mcp_server`. Clients
   benötigen diesen Alias, nicht den Anzeigenamen - siehe [CLI-MCP-Server verwenden](Using_CLI_MCP_servers.md).

Wie bei Agenten sollten Änderungen an einer veröffentlichten Version in einer neuen Version erfolgen.
Starten Sie laufende MCP-Server nach Änderungen an Tools, Skills, Anweisungen oder der Version neu.

## Tools auswählen

Tools sind dieselben Prototypen, die auch Agenten verwenden. Tragen Sie sie unter `tools` in
`CONFIG_UXON` der Version ein und geben Sie jedem Tool bei Bedarf einen Namen und eine Beschreibung,
die dem Assistenten sagt, wann es nützlich ist. Beispiel für eine schreibgeschützte Modellsuche:

```json
{
  "tools": {
    "SearchModel": {
      "alias": "axenox.GenAI.ModelSearchTool",
      "description": "Searches model components and their usages."
    }
  }
}
```

Alternativ - oder zusätzlich - [weisen Sie der Version Skills zu](#skills-verwenden).

Tools laufen mit den Berechtigungen des Betriebssystembenutzers, unter dem der MCP-Server läuft.
Bieten Sie nur Tools an, die dieser Benutzer verwenden darf, und bevorzugen Sie für Assistenten
schreibgeschützte Tools.

## Anweisungen schreiben

Wie Agenten brauchen auch MCP-Server gute Anweisungen. Schreiben Sie sie als Markdown in das Feld
**Instructions** der Version: Erklären Sie, wofür die Tools gedacht sind, in welcher Reihenfolge man
sie verwendet und was zu vermeiden ist. Der Server übermittelt diese Anweisungen an den Client,
der entscheidet, wie er sie mit seinem Assistenten verwendet.

Wie Agenten-Anweisungen können sie [Concepts](../AI/Concepts/index.md) als `[#Platzhalter#]`
enthalten. Diese werden beim Start des MCP-Servers aufgelöst, nicht für jede Client-Nachricht.
Schreiben Sie keine Geheimnisse in Anweisungen oder Concept-Ausgaben - jeder verbundene Client erhält den Text.

## Concepts verwenden

Konfigurieren Sie Concepts in `CONFIG_UXON` der Version und setzen Sie ihre Namen in das Feld
**Instructions**, beispielsweise `Plattformdokumentation:\n\n[#platform_docs#]`:

```json
{
  "concepts": {
    "platform_docs": {
      "alias": "axenox.GenAI.AppDocsConcept",
      "app_alias": "exface.Core",
      "starting_page": "index.md",
      "depth": 0
    }
  }
}
```

Concepts erhalten den MCP-Server als Task-Handler und einen leeren Start-Prompt: keine externen
Chat-Nachrichten, Konversation, ausgewählten Eingabedaten, Seite oder Widget. Sie können serverseitigen
Kontext wie Dokumentation, konfigurierte Datenquellen und den authentifizierten Benutzer verwenden.
Formel- und Konfigurationsplatzhalter werden mit demselben Mechanismus wie bei Agenten aufgelöst.

Jedes Concept prüft weiterhin selbst, welchen Kontext es benötigt. Von Concepts ausgelöste Fehler
oder nicht aufgelöste Anweisungsplatzhalter verhindern den Start und erscheinen im Serverprotokoll;
bestehendes prototypspezifisches Fallback-Verhalten bleibt unverändert. Beispielsweise kann
`[#~input:UID#]` ohne Eingabedaten nicht aufgelöst werden. Von Concepts beigesteuerte Tools werden
über MCP bereitgestellt. Starten Sie den MCP-Server neu, um generierte Anweisungen nach Änderungen
an Concepts oder deren Quelldaten zu aktualisieren.

## Skills verwenden

Weisen Sie der Endpunktversion [Skills](../AI/Skills/index.md) zu, um Tools, Anweisungen und Concepts
wiederzuverwenden. Direkte und verschachtelte Skill-Tools werden über MCP
veröffentlicht. Ein direkt in der Version konfiguriertes Tool ersetzt ein gleichnamiges Skill-Tool.

Anweisungen zugeordneter Skills werden in Zuordnungsreihenfolge nach den Anweisungen der Version
angehängt. Leere Skill-Anweisungen werden übersprungen; Skills können auch bei leerem Versionsfeld
alle Anweisungen liefern. Innerhalb von Skill-Anweisungen werden Platzhalter verschachtelter Skills
nur an den referenzierten Stellen aufgelöst. Skill-Concepts verwenden denselben
[Start-Kontext](#concepts-verwenden) wie Endpunkt-Concepts, auch innerhalb verschachtelter Skills.
Von Concepts beigesteuerte Tools und verschachtelte Skill-Tools bleiben verfügbar, auch wenn
ihr Anweisungsplatzhalter nicht verwendet wird.

Existiert ein zugeordneter Skill nicht mehr, wird er beim Laden des MCP-Servers übersprungen.
Eine als Warnung protokollierte Exception im Serverprotokoll nennt den fehlenden Skill und die
betroffene Endpunktversion. Andere zugeordnete Skills werden weiterhin geladen.

Nach einer Änderung eines Skills oder seiner Zuordnung muss der MCP-Prozess neu gestartet werden.
Skills sind nicht versioniert. Eine Skill-Änderung wirkt sich daher nach dem Neustart auf alle
Endpunktversionen aus, die diesen Skill verwenden. MCP-Clients entscheiden, wie sie die
übermittelten Anweisungen mit ihrem Assistenten verwenden.

## Aufrufe in Konversationen gruppieren

Jeder Aufruf wird in einer Konversation festgehalten, damit Sie nachvollziehen können, was Assistenten
getan haben. Zeitlich nahe Aufrufe bilden eine Konversation. Optionale Eigenschaften in `CONFIG_UXON`
der Version ändern das:

| UXON-Eigenschaft | Standard | Bedeutung |
| --- | --- | --- |
| `conversation_inactivity_timeout_seconds` | `300` | Sekunden ohne Aufruf, nach denen eine neue Konversation beginnt. |
| `conversation_grouping_scope` | `"session"` | `"session"` hält die Aufrufe einer Client-Sitzung zusammen. `"user"` fasst auch Sitzungen desselben Benutzers zusammen, wodurch getrennte Clients und Chats vermischt werden können. |
| `devmode` | `false` | Kennzeichnet neue Konversationen als Entwicklungsaktivität, damit sie nicht in die Produktivstatistik eingehen. |

## Aufrufe und Fehler prüfen

Wählen Sie unter **Administration → AI → MCP Servers** den Endpoint und öffnen Sie **Details** für eine
Konversation. **Conversation** zeigt Nachrichten und Warnungen, **Tool calls** jeden Aufruf mit
Argumenten und Ergebnis. Ohne Chat-Kennung vom Client ist eine Konversation eine MCP-Sitzung, nicht
zwingend ein Chat in der IDE.

Schlägt ein Tool fehl, endet sein Ergebnis im Client mit `Log ID: xxx`. Suchen Sie diese ID im
Power-UI-Fehlermonitor, um die Details zu öffnen. Die ID gehört zu der Installation, in der der
MCP-Server läuft - eine Log-ID im Inhalt der HTTP-Antwort eines Webservices gehört dagegen zu diesem
entfernten Dienst.

Startet der Server gar nicht, zeigt die IDE in ihrer MCP-Ausgabe den Fehlertext und eine `Log ID`.
Verwenden Sie diese ID genauso im Fehlermonitor.

## Nächste Schritte

- [VS Code oder PhpStorm verbinden](Using_CLI_MCP_servers.md)
- [Endpoint mit MCP Inspector prüfen](Testing_MCP_Servers.md)
- [Wie MCP-Server intern funktionieren](../Development/MCP/index.md)
