"""Local staging calculator. The worker sees only the public engine jail and request stdin."""
import ctypes
import json
import os
import resource
import socketserver
import subprocess

SOCKET = "/run/poe-companion-calculator.sock"
LIMIT = 524288
seccomp = ctypes.CDLL("libseccomp.so.2", use_errno=True)
seccomp.seccomp_init.argtypes = [ctypes.c_uint32]
seccomp.seccomp_init.restype = ctypes.c_void_p
seccomp.seccomp_syscall_resolve_name.argtypes = [ctypes.c_char_p]
seccomp.seccomp_rule_add.argtypes = [ctypes.c_void_p, ctypes.c_uint32, ctypes.c_int, ctypes.c_uint]
seccomp.seccomp_load.argtypes = [ctypes.c_void_p]
seccomp.seccomp_release.argtypes = [ctypes.c_void_p]

def restrict(game):
    os.chroot("/opt/pob-jail")
    os.chdir("/" + game + "/src")
    os.setgroups([])
    os.setgid(65534)
    os.setuid(65534)
    resource.setrlimit(resource.RLIMIT_CPU, (18, 18))
    resource.setrlimit(resource.RLIMIT_AS, (1024**3, 1024**3))
    resource.setrlimit(resource.RLIMIT_FSIZE, (0, 0))
    resource.setrlimit(resource.RLIMIT_CORE, (0, 0))
    resource.setrlimit(resource.RLIMIT_NPROC, (0, 0))
    ctx = seccomp.seccomp_init(0x7fff0000)  # allow default
    if not ctx:
        raise RuntimeError("seccomp unavailable")
    for call in (b"socket", b"socketpair", b"connect", b"ptrace", b"process_vm_readv", b"process_vm_writev", b"io_uring_setup", b"clone", b"clone3", b"fork", b"vfork"):
        number = seccomp.seccomp_syscall_resolve_name(call)
        if number >= 0 and seccomp.seccomp_rule_add(ctx, 0x50001, number, 0) != 0:
            raise RuntimeError("cannot install worker limits")
    if seccomp.seccomp_load(ctx) != 0:
        raise RuntimeError("cannot isolate worker")
    seccomp.seccomp_release(ctx)

class Calculator(socketserver.StreamRequestHandler):
    def handle(self):
        self.request.settimeout(4)
        try:
            data = self.rfile.readline(LIMIT + 1)
            if len(data) > LIMIT or not data.endswith(b"\n"):
                raise ValueError("request size")
            request = json.loads(data)
            game = request["game"]
            if game not in ("poe1", "poe2"):
                raise ValueError("unknown game")
            env = dict(CI="true", HOME="/", LUA_PATH="../runtime/lua/?.lua;../runtime/lua/?/init.lua;;", LUA_CPATH="/lib/lua/?.so")
            result = subprocess.run(["/bin/luajit", "/compare.lua"], input=data, capture_output=True, timeout=20,
                                    env=env, preexec_fn=lambda: restrict(game), check=True)
            line = result.stdout.splitlines()[-1]
            if not line.startswith(b"COMPANION_RESULT ") or len(line) > 4096:
                raise ValueError("unverified calculation")
            response = json.loads(line.removeprefix(b"COMPANION_RESULT "))
        except (ValueError, KeyError, TypeError, OSError, subprocess.SubprocessError, IndexError):
            response = {"error": "unable to verify this build change"}
        self.wfile.write(json.dumps(response).encode() + b"\n")

if __name__ == "__main__":
    if os.path.exists(SOCKET):
        os.unlink(SOCKET)
    with socketserver.UnixStreamServer(SOCKET, Calculator) as server:
        os.chown(SOCKET, 0, 33)
        os.chmod(SOCKET, 0o660)
        server.serve_forever()
