Option Explicit

' IETI SEVS - shared-server client launcher
'
' Use this on a PC/laptop that should NOT keep its own copy of the database.
' It opens the single IETI SEVS server that runs on another device (the "host").
'
' The host address is read from ops\server-url.txt.
' If that file is missing, the default below is used.

Const DEFAULT_SERVER_URL = "http://192.168.100.2:8000"

Dim fso, shell, baseDir, serverUrl, loginUrl, healthUrl

Set fso = CreateObject("Scripting.FileSystemObject")
Set shell = CreateObject("WScript.Shell")

baseDir = fso.GetParentFolderName(WScript.ScriptFullName)
If LCase(fso.GetFileName(baseDir)) = "ops" Then
    baseDir = fso.GetParentFolderName(baseDir)
End If

serverUrl = NormalizeBaseUrl(ReadServerUrl())
loginUrl = serverUrl & "/login"
healthUrl = serverUrl & "/up"

If Not IsUrlUp(healthUrl) Then
    ' Try to find the host automatically (it may have a new IP address).
    ' check-server.ps1 scans the network and updates ops\server-url.txt.
    shell.Run "powershell -NoProfile -ExecutionPolicy Bypass -File """ & baseDir & "\ops\check-server.ps1""", 1, True

    serverUrl = NormalizeBaseUrl(ReadServerUrl())
    loginUrl = serverUrl & "/login"
    healthUrl = serverUrl & "/up"
End If

If Not IsUrlUp(healthUrl) Then
    MsgBox "The shared IETI SEVS server is not reachable at:" & vbCrLf & vbCrLf & _
        serverUrl & vbCrLf & vbCrLf & _
        "Please check:" & vbCrLf & _
        "  1. The host device (laptop/PC) is turned on and awake." & vbCrLf & _
        "  2. IETI SEVS is running on that host (double-click its IETI SEVS shortcut)." & vbCrLf & _
        "  3. Both devices are connected to the same network." & vbCrLf & _
        "  4. ops\allow-lan-access.bat was run as Administrator on the host." & vbCrLf & _
        "  5. The address in ops\server-url.txt is correct." & vbCrLf & vbCrLf & _
        "This device does not use its own database; it uses the host's database.", _
        16, "IETI SEVS"
    WScript.Quit 1
End If

shell.Run loginUrl, 1, False

' ---------------------------------------------------------------------------

Function ReadServerUrl()
    Dim path, f, value

    ReadServerUrl = DEFAULT_SERVER_URL
    path = baseDir & "\ops\server-url.txt"

    If Not fso.FileExists(path) Then Exit Function

    On Error Resume Next
    Set f = fso.OpenTextFile(path, 1)
    If Err.Number = 0 Then
        Do While Not f.AtEndOfStream
            value = Trim(f.ReadLine)
            If Len(value) > 0 Then
                If Left(value, 1) <> "#" And Left(value, 1) <> ";" Then
                    ReadServerUrl = value
                    Exit Do
                End If
            End If
        Loop
        f.Close
    End If
    Err.Clear
    On Error GoTo 0
End Function

Function NormalizeBaseUrl(url)
    Dim value

    value = Trim(url)
    If value = "" Then value = DEFAULT_SERVER_URL

    If Left(LCase(value), 7) <> "http://" And Left(LCase(value), 8) <> "https://" Then
        value = "http://" & value
    End If

    Do While Right(value, 1) = "/"
        value = Left(value, Len(value) - 1)
    Loop

    ' Accept either the base address or the full login page.
    If LCase(Right(value, 6)) = "/login" Then
        value = Left(value, Len(value) - 6)
    End If

    NormalizeBaseUrl = value
End Function

Function IsUrlUp(url)
    Dim http

    IsUrlUp = False
    On Error Resume Next

    Set http = CreateObject("WinHttp.WinHttpRequest.5.1")
    http.SetTimeouts 1500, 1500, 1500, 3000
    http.Open "GET", url, False
    http.Send

    If Err.Number = 0 Then
        If http.Status = 200 Or http.Status = 302 Then IsUrlUp = True
    End If

    Err.Clear
    On Error GoTo 0
End Function
