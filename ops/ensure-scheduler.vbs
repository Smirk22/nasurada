Option Explicit

' Starts the Laravel scheduler when it is not already running.
' Safe to run repeatedly: it exits when a php.exe process running
' "artisan schedule:work" already exists.

Dim fso, shell, baseDir

Set fso = CreateObject("Scripting.FileSystemObject")
Set shell = CreateObject("WScript.Shell")

baseDir = fso.GetParentFolderName(WScript.ScriptFullName)
If LCase(fso.GetFileName(baseDir)) = "ops" Then
    baseDir = fso.GetParentFolderName(baseDir)
End If

If SchedulerRunning() Then WScript.Quit 0

shell.Run "cmd /c cd /d """ & baseDir & """ && php artisan schedule:work >> storage\logs\scheduler.log 2>&1", 0, False

WScript.Quit 0

' Checks all php.exe processes for the schedule:work command so clicking the
' IETI SEVS shortcut more than once does not start duplicate schedulers.
Function SchedulerRunning()
    Dim wmi, processes, proc, commandLine

    SchedulerRunning = False

    On Error Resume Next
    Set wmi = GetObject("winmgmts:\\.\root\cimv2")
    If Err.Number <> 0 Then
        Err.Clear
        Exit Function
    End If

    Set processes = wmi.ExecQuery("SELECT CommandLine FROM Win32_Process WHERE Name = 'php.exe'")

    If Err.Number = 0 Then
        For Each proc In processes
            commandLine = ""
            If Not IsNull(proc.CommandLine) Then
                commandLine = LCase(proc.CommandLine)
            End If

            If InStr(commandLine, "artisan schedule:work") > 0 Then
                SchedulerRunning = True
                Exit Function
            End If
        Next
    End If

    Err.Clear
    On Error GoTo 0
End Function
