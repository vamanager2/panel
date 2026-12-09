@extends('layouts.admin')
@include('partials/admin.settings.nav', ['activeTab' => 'relay'])

@section('title')
    Relay Settings
@endsection

@section('content-header')
    <h1>Relay Settings<small>Public game addresses for nodes that cannot forward ports.</small></h1>
    <ol class="breadcrumb">
        <li><a href="{{ route('admin.index') }}">Admin</a></li>
        <li class="active">Settings</li>
    </ol>
@endsection

@section('content')
    @yield('settings::nav')
    <div class="row">
        <div class="col-xs-12">
            <form action="" method="POST">
                <div class="box">
                    <div class="box-header with-border">
                        <h3 class="box-title">New nodes</h3>
                    </div>
                    <div class="box-body">
                        <div class="row">
                            <div class="form-group col-md-4">
                                <label class="control-label">Default provider</label>
                                <select class="form-control" name="vamanager:relay:default_provider">
                                    @foreach(['playit' => 'playit.gg', 'pangolin' => 'Pangolin (your VPS)', 'direct' => 'Direct (port forwarding)'] as $value => $label)
                                        <option value="{{ $value }}" @if(old('vamanager:relay:default_provider', config('vamanager.relay.default_provider')) === $value) selected @endif>{{ $label }}</option>
                                    @endforeach
                                </select>
                                <p class="text-muted small">Node owners can change it on the Nodes page.</p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="box">
                    <div class="box-header with-border">
                        <h3 class="box-title">Pangolin @if($pangolinConfigured)<span class="label label-success">Configured</span>@endif</h3>
                    </div>
                    <div class="box-body">
                        <p class="text-muted small">
                            A self-hosted Pangolin server on a VPS. Enable the Integration API and raw TCP/UDP resources
                            (<code>allow_raw_resources: true</code>), open the game ports on the VPS, and create an API key
                            with access to sites and resources. See docs/RELAY.md.
                        </p>
                        <div class="row">
                            <div class="form-group col-md-6">
                                <label class="control-label">Dashboard URL</label>
                                <input type="url" class="form-control" name="vamanager:relay:pangolin:url" placeholder="https://pangolin.example.com" value="{{ old('vamanager:relay:pangolin:url', config('vamanager.relay.pangolin.url')) }}">
                                <p class="text-muted small">Nodes' connectors connect here.</p>
                            </div>
                            <div class="form-group col-md-6">
                                <label class="control-label">Integration API URL</label>
                                <input type="url" class="form-control" name="vamanager:relay:pangolin:api_url" placeholder="https://api.pangolin.example.com/v1" value="{{ old('vamanager:relay:pangolin:api_url', config('vamanager.relay.pangolin.api_url')) }}">
                            </div>
                            <div class="form-group col-md-6">
                                <label class="control-label">API key</label>
                                <input type="password" class="form-control" name="vamanager:relay:pangolin:api_key" autocomplete="new-password" placeholder="@if($hasPangolinKey)Stored. Leave empty to keep it.@endif">
                                @if($hasPangolinKey)
                                    <label class="small"><input type="checkbox" name="clear:vamanager:relay:pangolin:api_key" value="1"> Remove the stored key</label>
                                @endif
                            </div>
                            <div class="form-group col-md-6">
                                <label class="control-label">Organization ID</label>
                                <input type="text" class="form-control" name="vamanager:relay:pangolin:org_id" value="{{ old('vamanager:relay:pangolin:org_id', config('vamanager.relay.pangolin.org_id')) }}">
                            </div>
                            <div class="form-group col-md-6">
                                <label class="control-label">Public host <span class="field-optional"></span></label>
                                <input type="text" class="form-control" name="vamanager:relay:pangolin:public_host" placeholder="relay.example.com" value="{{ old('vamanager:relay:pangolin:public_host', config('vamanager.relay.pangolin.public_host')) }}">
                                <p class="text-muted small">The address players connect to. Defaults to the dashboard's host.</p>
                            </div>
                            <div class="form-group col-md-6">
                                <label class="control-label">Public port range <span class="field-optional"></span></label>
                                <input type="text" class="form-control" name="vamanager:relay:pangolin:port_range" placeholder="30000-30999" value="{{ old('vamanager:relay:pangolin:port_range', config('vamanager.relay.pangolin.port_range')) }}">
                                <p class="text-muted small">Leave empty to use each server's own port. Set a range when several nodes share this Pangolin server (they all use 25565).</p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="box">
                    <div class="box-header with-border">
                        <h3 class="box-title">Friendly names (Cloudflare DNS) @if($dnsConfigured)<span class="label label-success">Configured</span>@endif</h3>
                    </div>
                    <div class="box-body">
                        <p class="text-muted small">
                            Optional. Each server gets <code>&lt;name&gt;.&lt;game domain&gt;</code>; Java servers also get an SRV record so
                            players need no port. The token needs <strong>Zone &gt; DNS &gt; Edit</strong> on the zone.
                        </p>
                        <div class="row">
                            <div class="form-group col-md-4">
                                <label class="control-label">Game domain</label>
                                <input type="text" class="form-control" name="vamanager:relay:dns:domain" placeholder="play.example.com" value="{{ old('vamanager:relay:dns:domain', config('vamanager.relay.dns.domain')) }}">
                            </div>
                            <div class="form-group col-md-4">
                                <label class="control-label">Zone ID</label>
                                <input type="text" class="form-control" name="vamanager:relay:dns:zone_id" value="{{ old('vamanager:relay:dns:zone_id', config('vamanager.relay.dns.zone_id')) }}">
                            </div>
                            <div class="form-group col-md-4">
                                <label class="control-label">API token</label>
                                <input type="password" class="form-control" name="vamanager:relay:dns:cloudflare_token" autocomplete="new-password" placeholder="@if($hasCloudflareToken)Stored. Leave empty to keep it.@endif">
                                @if($hasCloudflareToken)
                                    <label class="small"><input type="checkbox" name="clear:vamanager:relay:dns:cloudflare_token" value="1"> Remove the stored token</label>
                                @endif
                            </div>
                        </div>
                    </div>
                    <div class="box-footer">
                        {{ csrf_field() }}
                        <button type="submit" name="_method" value="PATCH" class="btn btn-sm btn-primary pull-right">Save</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
@endsection
