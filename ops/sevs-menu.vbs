Option Explicit

' IETI SEVS unified launcher.
' Opens ops\sevs-menu.ps1 without a console window. The menu calls the
' existing scripts in this folder (host, client, RFID bridge, backups, etc.).

Dim fso, shell, opsDir, menuScript, command

Set fso = CreateObject("Scripting.FileSystemObject")
Set shell = CreateObject("WScript.Shell")

opsDir = fso.GetParentFolderName(WScript.ScriptFullName)
menuScript = opsDir & "\sevs-menu.ps1"

If Not fso.FileExists(menuScript) Then
    MsgBox "Cannot find:" & vbCrLf & vbCrLf & menuScript & vbCrLf & vbCrLf & _
        "Copy the full ops folder and try again.", 16, "IETI SEVS"
    WScript.Quit 1
End If

command = "powershell.exe -NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File """ & menuScript & """"
shell.Run command, 0, False
