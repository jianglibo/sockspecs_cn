"""Verify isolated nginx route installation and rollback without touching a host."""
import importlib.util
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

spec = importlib.util.spec_from_file_location('remote', Path(__file__).resolve().parents[1] / 'tools/deploy/remote-site.py')
remote = importlib.util.module_from_spec(spec)
spec.loader.exec_module(remote)

class DeployTest(unittest.TestCase):
    def test_route_and_idempotence(self):
        self.exercise(False)

    def test_failed_config_rolls_back(self):
        self.exercise(True)

    def test_payment_route_isolated_idempotent_and_rollback(self):
        with tempfile.TemporaryDirectory() as temp:
            config = Path(temp) / 'nginx.conf'
            original = 'server {\n    location / { try_files $uri /index.php; }\n}\n'
            config.write_text(original)
            realpath = Path
            def path(value):
                return config if str(value) == '/etc/nginx/conf.d/sockspecs-cn.conf' else realpath(value)
            with patch.object(remote, 'Path', path), patch.object(remote, 'run') as run:
                remote.publish_payment_route()
                self.assertEqual(config.read_text(), original.replace('    location / {', remote.ALIPAY_LOCATION + '    location / {'))
                remote.publish_payment_route()
                self.assertEqual(run.call_count, 2)
                config.write_text(original)
                run.side_effect = [RuntimeError('nginx check failed'), None, None]
                with self.assertRaises(RuntimeError): remote.publish_payment_route()
                self.assertEqual(config.read_text(), original)

    def exercise(self, fail):
        with tempfile.TemporaryDirectory() as temp:
            site = Path(temp)
            public = site / 'public'; public.mkdir()
            tool = site / 'current/static/md2wx'; tool.mkdir(parents=True)
            (tool / 'index.html').write_text('static')
            config = site / 'nginx.conf'
            original = 'server {\n    location / { try_files $uri /index.php; }\n}\n'
            config.write_text(original)
            realpath = Path
            def path(value):
                return config if str(value) == '/etc/nginx/conf.d/sockspecs-cn.conf' else realpath(value)
            calls = []
            def run(args):
                calls.append(args)
                if fail and len(calls) == 1:
                    raise RuntimeError('nginx check failed')
            with patch.object(remote, 'SITE', site), patch.object(remote, 'PUBLIC', public), patch.object(remote, 'Path', path), patch.object(remote, 'run', run):
                if fail:
                    with self.assertRaises(RuntimeError): remote.publish_static_tool()
                    self.assertEqual(config.read_text(), original)
                    self.assertFalse((public / 'md2wx').is_symlink())
                else:
                    remote.publish_static_tool()
                    self.assertEqual(config.read_text(), original.replace('    location / {', remote.MD2WX_LOCATION + '    location / {'))
                    self.assertEqual((public / 'md2wx').resolve(), tool)
                    remote.publish_static_tool()
                    self.assertEqual(len(calls), 2)

if __name__ == '__main__': unittest.main()
