import hashlib
import http.client
import json
import os
from pathlib import Path, PurePosixPath
import subprocess
import sys
from urllib.parse import unquote, urlencode, urlsplit
from zipfile import ZipFile


def package_repository(dist):
    packages = []
    required = {
        'LICENSE', 'README.md', 'CHANGELOG.md', 'SECURITY.md', 'composer.json',
        'config/lqa.php', 'resources/views/app.blade.php', 'stubs/generator/routes.php.stub',
        'src/LaravelQuickAdminServiceProvider.php',
    }
    roots = {
        'LICENSE', 'README.md', 'CHANGELOG.md', 'SECURITY.md', 'composer.json',
        'config', 'database', 'resources', 'routes', 'src', 'stubs',
    }
    for letter, version in [('a', '1.0.0'), ('b', '1.0.1')]:
        path = dist / f'lqa-{letter}.zip'
        with ZipFile(path) as archive:
            paths = [PurePosixPath(name) for name in archive.namelist()]
            files = {str(path) for path in paths}
            assert required <= files, f"{path.name} is missing {sorted(required - files)}"
            assert any(str(path).startswith('database/migrations/') for path in paths)
            assert all(path.parts[0] in roots and '..' not in path.parts and not path.is_absolute()
                       and not any(part.startswith('.') for part in path.parts) for path in paths)
            manifest = json.loads(archive.read('composer.json'))
        manifest.update(version=version, dist={
            'type': 'zip', 'url': path.as_uri(), 'shasum': hashlib.sha1(path.read_bytes()).hexdigest(),
        })
        packages.append(manifest)
    print(json.dumps({'type': 'package', 'package': packages}))


class Client:
    def __init__(self, version):
        self.cookies = {}
        self.version = version

    def request(self, method, path, expected, fields=None, inertia=False):
        conn = http.client.HTTPConnection('127.0.0.1', 18733, timeout=10)
        headers = {'Host': 'laravel-quick-admin.test', 'Accept': 'application/json'}
        if self.cookies:
            headers['Cookie'] = '; '.join(f'{name}={value}' for name, value in self.cookies.items())
        if inertia:
            headers.update({'X-Inertia': 'true', 'X-Inertia-Version': self.version})
        body = None
        if method not in {'GET', 'HEAD'}:
            headers['Content-Type'] = 'application/x-www-form-urlencoded'
            headers['X-XSRF-TOKEN'] = unquote(self.cookies['XSRF-TOKEN'])
            body = urlencode(fields or {})
        try:
            conn.request(method, path, body, headers)
            response = conn.getresponse()
            for name, cookie in response.getheaders():
                if name.lower() == 'set-cookie':
                    key, value = cookie.split(';', 1)[0].split('=', 1)
                    self.cookies[key] = value
            content = response.read()
            assert response.status == expected, f'{method} {path}: expected {expected}, got {response.status}'
            return dict(response.getheaders()), json.loads(content) if inertia else content
        finally:
            conn.close()

    def page(self, path, component):
        headers, response = self.request('GET', path, 200, inertia=True)
        assert headers.get('X-Inertia') == 'true'
        assert response['component'] == component
        return response['props']

    def login(self, role):
        self.request('GET', '/admin/login', 200)
        headers, _ = self.request('POST', '/admin/login', 302, {
            'email': f'{role}@lqa-ci.test', 'password': os.environ['LQA_CI_PASSWORD'],
        })
        assert urlsplit(headers['Location']).path == '/admin'


def check_release(phase, release):
    manifest_file = release / 'public/build/manifest.json'
    manifest = json.loads(manifest_file.read_text())
    version = subprocess.check_output(['php', '-r', 'echo hash_file("xxh128", $argv[1]);', str(manifest_file)], text=True)
    guest = Client(version)
    guest.request('GET', '/admin/products', 401)
    for page, entry in [('/', 'resources/js/app.js'), ('/admin/login', 'resources/js/lqa/app.tsx')]:
        _, html = guest.request('GET', page, 200)
        path = '/build/' + manifest[entry]['file']
        assert path.encode() in html, f'{page} is missing {path}'
        _, asset = guest.request('GET', path, 200)
        assert asset == (release / 'public' / path.lstrip('/')).read_bytes()

    expected_brand = 'Laravel Quick Admin T7.3' if phase == 'deployed' else 'Laravel Quick Admin'
    reader = Client(version)
    reader.login('reader')
    assert reader.page('/admin', 'dashboard')['branding']['name'] == expected_brand
    reader.page('/admin/profile', 'profile/edit')
    for route in ('/admin/menu', '/admin/admins', '/admin/release-restricted'):
        reader.request('GET', route, 403)
    assert reader.page('/admin/products/create', 'products/create')['actions']['save'] == '/admin/products'
    slug = f'archive-{phase}'
    reader.request('POST', '/admin/products', 302, {
        'name': f'Archive {phase}', 'slug': slug, 'price': '13.75',
    })
    index = reader.page('/admin/products', 'products/index')
    assert any(item['title'] == 'Products' for item in index['menu'])
    rows = {row['slug']: row for row in index['records']}
    assert ('archive-deployed' in rows) == (phase != 'baseline')
    path = '/admin/products/' + str(rows[slug]['product_key'])
    reader.request('PATCH', path, 302, {'price': '17.25'})
    assert reader.page(path, 'products/show')['record']['price'] == '17.25'
    if phase != 'deployed':
        reader.request('DELETE', path, 302)
        reader.request('GET', path, 404)
    if phase == 'rollback':
        retained = '/admin/products/' + str(rows['archive-deployed']['product_key'])
        assert reader.page(retained, 'products/show')['record']['price'] == '17.25'

    admin = Client(version)
    admin.login('admin')
    admin.page('/admin/menu', 'menu/index')
    admin.page('/admin/admins', 'admins/index')
    admin.request('GET', '/admin/release-restricted', 204)
    print(f'{phase}: assets, sessions, default CRUD, management permissions and shared DB passed')


if __name__ == '__main__':
    mode = sys.argv[1]
    path = Path(sys.argv[2]).resolve()
    if mode == 'archive':
        package_repository(path)
    else:
        check_release(mode, path)
