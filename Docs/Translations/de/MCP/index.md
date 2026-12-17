# MCP-Server

[English](../../../MCP/index.md)

Das Model Context Protocol (MCP) erlaubt KI-Assistenten in Werkzeugen wie VS Code oder PhpStorm,
Tools Ihrer Power-UI-Installation zu nutzen - zum Beispiel, um das Metamodell zu durchsuchen
oder Tickets zu lesen und zu schreiben. Sie konfigurieren einen MCP-Server in Power UI ähnlich
wie einen KI-Agenten: Sie wählen seine Tools, hinterlegen Anweisungen für den Assistenten und
veröffentlichen eine Version. Die IDE startet den Server bei Bedarf.

## So funktioniert es

```mermaid
flowchart LR
    Dev(["Entwickler"])

    subgraph Client["Ihr Computer"]
        VSC["VS Code<br/>Copilot Chat"]
    end

    LLM["LLM<br/>(Modellanbieter)"]

    subgraph PowerUI["Power-UI-Installation"]
        MCP["MCP-Server<br/>(von VS Code gestartet)"]
        WB["Workbench<br/>führt die Tools mit Ihren Berechtigungen aus"]
        Data[("Apps, Modell<br/>und Datenquellen")]
        Log[("Fehlerprotokoll und<br/>Konversationsübersicht")]
    end

    Dev -->|"stellt eine Frage"| VSC
    VSC <-->|"Prompts, Tool-Anfragen,<br/>Antworten"| LLM
    VSC <-->|"listet und ruft Tools auf<br/>(MCP über stdio)"| MCP
    MCP -->|"Tool-Aufruf"| WB
    WB -->|"liest / schreibt"| Data
    WB -->|"protokolliert jeden Aufruf<br/>und jeden Fehler"| Log
    WB -->|"Tool-Ergebnis"| MCP
```

- Das **LLM ist nur mit VS Code verbunden**. Es spricht nie direkt mit Power UI: Es bittet VS Code,
  ein Tool aufzurufen, und VS Code leitet die Anfrage an den MCP-Server weiter.
- Die **Workbench führt das Tool aus** - mit den Berechtigungen des Betriebssystembenutzers, der den
  MCP-Server betreibt - und gibt das Ergebnis an VS Code zurück.
- Die **Workbench übernimmt die Protokollierung**: Jeder Aufruf steht in der Konversationsübersicht,
  jeder Fehler im regulären Fehlerprotokoll. Weder das LLM noch die IDE schreiben diese Protokolle.

## MCP-Server und Agenten

MCP-Server werden sehr ähnlich wie [KI-Agenten](../AI/Agents/index.md) konfiguriert:

| | KI-Agent | MCP-Server |
| --- | --- | --- |
| Konfiguriert unter | **Administration → AI** | **Administration → AI → MCP Servers** |
| Versionen | Ja - eine aktivierte Version veröffentlicht Änderungen | Ja - eine aktivierte Version veröffentlicht Änderungen |
| [Tools](../AI/Tools/index.md) | Ja | Ja - dieselben Tool-Prototypen |
| [Skills](../AI/Skills/index.md) | Ja | Ja - nur ihre Tools werden verwendet |
| Anweisungen | Ja, mit [Concepts](../AI/Concepts/index.md) als Platzhaltern | Ja, aber statischer Text ohne Platzhalter |
| LLM-Verbindung | Erforderlich | Nicht nötig - das LLM läuft im Client |
| Wer mit dem LLM spricht | Der Agent | Der Client (VS Code, PhpStorm, ...) |

## Inhalt

- [MCP-Server anlegen](Creating_MCP_servers.md) - Tools, Anweisungen und Überwachung eines Endpoints konfigurieren
- [CLI-MCP-Server verwenden](Using_CLI_MCP_servers.md) - VS Code oder PhpStorm mit einem Endpoint verbinden
- [MCP-Server testen](Testing_MCP_Servers.md) - prüfen, was ein Endpoint anbietet
- [Entwicklungsdokumentation](../Development/MCP/index.md) - Architektur, Protokollierung und automatische Tests

## Fehler finden

Schlägt ein Tool fehl, enthält sein Ergebnis im Client eine `Log ID`. Suchen Sie sie im
Power-UI-Fehlermonitor, um alle Details zu sehen. Siehe
[MCP-Server anlegen](Creating_MCP_servers.md#aufrufe-und-fehler-prüfen).
