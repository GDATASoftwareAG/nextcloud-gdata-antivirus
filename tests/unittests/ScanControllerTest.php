<?php

// SPDX-FileCopyrightText: 2026 G DATA CyberDefense AG
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace unittests;

use ColinODell\PsrTestLogger\TestLogger;
use OCA\GDataVaas\Controller\ScanController;
use OCA\GDataVaas\Service\FileService;
use OCA\GDataVaas\Service\VerdictService;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\IAppConfig;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use VaasSdk\VaasVerdict;
use VaasSdk\Verdict;

#[AllowMockObjectsWithoutExpectations]
class ScanControllerTest extends TestCase {
	private VerdictService $verdictService;
	private FileService $fileService;
	private IUserSession $userSession;

	public function setUp(): void {
		parent::setUp();
		$this->verdictService = $this->createMock(VerdictService::class);
		$this->fileService = $this->createMock(FileService::class);
		$user = $this->createStub(IUser::class);
		$user->method('getUID')->willReturn('bob');
		$this->userSession = $this->createStub(IUserSession::class);
		$this->userSession->method('getUser')->willReturn($user);
	}

	private function createController(): ScanController {
		return new ScanController(
			'gdatavaas',
			$this->createStub(IRequest::class),
			$this->verdictService,
			$this->createStub(IAppConfig::class),
			$this->fileService,
			new TestLogger(),
			$this->userSession,
		);
	}

	public function testScan_fileNotAccessibleForUser_ShouldReturn404AndNotScan(): void {
		$this->fileService->expects($this->once())
			->method('getNodeFromFileIdForUser')
			->with(42, 'bob')
			->willThrowException(new NotFoundException());
		$this->verdictService->expects($this->never())->method('scanFileById');
		$this->fileService->expects($this->never())->method('setMaliciousPrefixIfActivated');
		$this->fileService->expects($this->never())->method('moveFileToQuarantineFolderIfDefined');

		$response = $this->createController()->scan(42);

		$this->assertSame(404, $response->getStatus());
	}

	public function testScan_noUserLoggedIn_ShouldReturn404AndNotScan(): void {
		$this->userSession = $this->createStub(IUserSession::class);
		$this->userSession->method('getUser')->willReturn(null);
		$this->fileService->expects($this->never())->method('getNodeFromFileIdForUser');
		$this->verdictService->expects($this->never())->method('scanFileById');

		$response = $this->createController()->scan(42);

		$this->assertSame(404, $response->getStatus());
	}

	public function testScan_maliciousFile_ShouldSetPrefixAndMoveToQuarantine(): void {
		$this->fileService->method('getNodeFromFileIdForUser')->willReturn($this->createStub(Node::class));
		$this->verdictService->method('scanFileById')->willReturn(
			VaasVerdict::from(['sha256' => '', 'verdict' => Verdict::MALICIOUS->value]));
		$this->fileService->expects($this->once())->method('setMaliciousPrefixIfActivated')->with(42);
		$this->fileService->expects($this->once())->method('moveFileToQuarantineFolderIfDefined')->with(42);

		$response = $this->createController()->scan(42);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['verdict' => 'Malicious'], $response->getData());
	}
}
