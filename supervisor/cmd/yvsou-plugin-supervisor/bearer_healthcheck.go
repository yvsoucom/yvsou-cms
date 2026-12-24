// SPDX-FileCopyrightText: 2026 Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"context"
	"crypto/tls"
	"crypto/x509"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"net/http"
	"net/url"
	"strings"
	"time"
)

const (
	bearerHealthPath    = "/internal/healthz"
	bearerHealthTimeout = 3 * time.Second
	bearerHealthMaxBody = 4 * 1024
)

type bearerHealthResponse struct {
	Status     string `json:"status"`
	InstanceID string `json:"instance_id"`
}

// checkBearerHealth verifies the plugin's HTTPS server certificate and then
// authenticates the exact runtime with its Supervisor-owned instance secret.
func checkBearerHealth(ctx context.Context, endpoint, expectedInstanceID, instanceSecret string, roots *x509.CertPool) error {
	if ctx == nil {
		return errors.New("health-check context is required")
	}
	if !idPattern.MatchString(expectedInstanceID) || !instanceSecretPattern.MatchString(instanceSecret) {
		return errors.New("expected plugin instance identity is invalid")
	}
	parsed, err := url.Parse(endpoint)
	if err != nil || parsed.Scheme != "https" || parsed.Host == "" ||
		parsed.User != nil || parsed.RawQuery != "" || parsed.Fragment != "" ||
		(parsed.Path != "" && parsed.Path != "/") {
		return errors.New("health-check endpoint must be an HTTPS origin without path, query, or fragment")
	}

	checkCtx, cancel := context.WithTimeout(ctx, bearerHealthTimeout)
	defer cancel()
	request, err := http.NewRequestWithContext(checkCtx, http.MethodGet, strings.TrimRight(endpoint, "/")+bearerHealthPath, nil)
	if err != nil {
		return fmt.Errorf("create bearer health request: %w", err)
	}
	request.Header.Set("Accept", "application/json")
	request.Header.Set("Authorization", "Bearer "+instanceSecret)
	request.Header.Set("X-Plugin-Instance-ID", expectedInstanceID)

	transport := &http.Transport{
		TLSClientConfig: &tls.Config{MinVersion: tls.VersionTLS12, RootCAs: roots},
		Proxy:           nil,
	}
	defer transport.CloseIdleConnections()
	client := &http.Client{
		Transport:     transport,
		Timeout:       bearerHealthTimeout,
		CheckRedirect: func(*http.Request, []*http.Request) error { return http.ErrUseLastResponse },
	}
	response, err := client.Do(request)
	if err != nil {
		return fmt.Errorf("authenticated bearer health request failed: %w", err)
	}
	defer response.Body.Close()
	if response.StatusCode != http.StatusOK {
		return fmt.Errorf("bearer health endpoint returned HTTP %d", response.StatusCode)
	}
	body, err := io.ReadAll(io.LimitReader(response.Body, bearerHealthMaxBody+1))
	if err != nil {
		return fmt.Errorf("read bearer health response: %w", err)
	}
	if len(body) == 0 || len(body) > bearerHealthMaxBody {
		return errors.New("bearer health response has an invalid size")
	}
	var health bearerHealthResponse
	decoder := json.NewDecoder(strings.NewReader(string(body)))
	decoder.DisallowUnknownFields()
	if err := decoder.Decode(&health); err != nil {
		return fmt.Errorf("decode bearer health response: %w", err)
	}
	if err := decoder.Decode(new(interface{})); err != io.EOF {
		return errors.New("bearer health response contains trailing data")
	}
	if health.Status != "ok" || health.InstanceID != expectedInstanceID {
		return errors.New("bearer health response does not match the expected instance")
	}
	return nil
}
