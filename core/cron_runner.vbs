Dim fso, scriptDir, phpScript
Set fso = CreateObject("Scripting.FileSystemObject")
scriptDir = fso.GetParentFolderName(WScript.ScriptFullName)
phpScript = scriptDir & "\cron_sync.php"
CreateObject("WScript.Shell").Run """C:\xampp\php\php.exe"" -f """ & phpScript & """", 0, False
